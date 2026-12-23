<?php

declare(strict_types=1);

namespace PWApi\IO;

use Closure;
use LogicException;
use PWApi\Exceptions\ConnectionException;
use PWApi\Exceptions\NoResponseException;

final class Connection
{
    private const CHUNK_BYTES = 65536;
    private const INTERRUPTED_WAIT_MICROSECONDS = 1000;

    private static array $connections = [];

    private mixed $stream = null;
    private bool $bBusy = false;
    private readonly FrameBuffer $received;
    private readonly CircuitBreaker $breaker;

    private function __construct(private readonly string $address, private readonly Endpoint $endpoint, private readonly Limits $limits)
    {
        $this->received = new FrameBuffer($limits->maxResponseBytes);
        $this->breaker = new CircuitBreaker($endpoint, $limits);
    }

    public static function to(Endpoint $endpoint, Limits $limits): self
    {
        if (self::$connections === [])
        {
            register_shutdown_function(self::closeUnfinished(...));
        }

        $address = "tcp://$endpoint->address/pwapi-" . implode('-', get_object_vars($limits));

        return self::$connections[$address] ??= new self($address, $endpoint, $limits);
    }

    public function send(string $frame): void
    {
        $this->run([$frame], 0, static fn(): ?int => null);
    }

    public function exchange(array $frames, Closure $match): array
    {
        return $this->run($frames, count($frames), $match);
    }

    private static function closeUnfinished(): void
    {
        foreach (self::$connections as $connection)
        {
            if ($connection->bBusy || !$connection->received->isEmpty())
            {
                $connection->close();
            }
        }
    }

    private function run(array $frames, int $expected, Closure $match): array
    {
        if ($this->bBusy)
        {
            throw new LogicException("The connection to {$this->endpoint->address} is already in use.");
        }

        if (!$this->breaker->allows())
        {
            throw new ConnectionException("{$this->endpoint->address} is failing; the next attempt is allowed after {$this->limits->breakerSeconds} s. Nothing was sent.");
        }

        $this->bBusy = true;
        $bFinished = false;

        try
        {
            $this->prepare();
            $answers = $this->transfer($frames, $expected, $match);
            $bFinished = true;
            $this->breaker->recordSuccess();

            return $answers;
        }
        finally
        {
            $this->bBusy = false;

            if (!$bFinished)
            {
                $this->close();
            }
        }
    }

    private function transfer(array $frames, int $expected, Closure $match): array
    {
        $answers = [];
        $total = count($frames);
        $queued = 0;
        $output = '';
        $written = 0;
        $bStarted = false;
        $deadline = Deadline::after($this->limits->responseMs);

        while (true)
        {
            while ($queued < $total && ($expected === 0 || $queued - count($answers) < $this->limits->pipeline))
            {
                $output = substr($output, $written) . $frames[$queued];
                $written = 0;
                $queued++;
            }

            $bWriting = $written < strlen($output);

            if (!$bWriting && count($answers) === $expected)
            {
                return $answers;
            }

            if ($deadline->hasExpired())
            {
                $this->breaker->recordFailure();

                throw $this->failure($bStarted, sprintf('%s did not answer within %d ms (%d of %d answers)', $this->endpoint->address, $this->limits->responseMs, count($answers), $expected));
            }

            [$bReadable, $bWritable] = $this->wait($bWriting, $deadline);

            if ($bWritable)
            {
                $count = @fwrite($this->stream, substr($output, $written, self::CHUNK_BYTES));

                if ($count === false)
                {
                    throw $this->failure($bStarted, "{$this->endpoint->address} closed the connection while receiving the request");
                }

                $written += $count;
                $bStarted = $bStarted || $count > 0;
            }

            if ($bReadable && !$this->receive())
            {
                throw $this->failure($bStarted, sprintf('%s closed the connection (%d of %d answers)', $this->endpoint->address, count($answers), $expected));
            }

            while (($frame = $this->received->next()) !== null)
            {
                $index = $match(...$frame);

                if ($index === null || isset($answers[$index]))
                {
                    continue;
                }

                $answers[$index] = $frame[1];
                $deadline = Deadline::after($this->limits->responseMs);
            }
        }
    }

    private function failure(bool $bStarted, string $reason): ConnectionException|NoResponseException
    {
        return $bStarted ? new NoResponseException("$reason. The server may have executed the request.") : new ConnectionException("$reason. Nothing was sent.");
    }

    private function wait(bool $bWriting, Deadline $deadline): array
    {
        $read = [$this->stream];
        $write = $bWriting ? [$this->stream] : null;
        $except = null;
        [$seconds, $microseconds] = $deadline->remaining();

        if (@stream_select($read, $write, $except, $seconds, $microseconds) === false)
        {
            usleep(self::INTERRUPTED_WAIT_MICROSECONDS);

            return [false, false];
        }

        return [$read !== [], $write !== null && $write !== []];
    }

    private function receive(): bool
    {
        $bytes = @fread($this->stream, self::CHUNK_BYTES);

        if ($bytes === false || $bytes === '')
        {
            return !feof($this->stream);
        }

        $this->received->append($bytes);

        return true;
    }

    private function prepare(): void
    {
        if ($this->stream !== null && !$this->discardPending())
        {
            $this->close();
        }

        if ($this->stream !== null)
        {
            return;
        }

        $this->open();

        if (!$this->discardPending())
        {
            $this->close();
            $this->open();
        }
    }

    private function discardPending(): bool
    {
        $deadline = Deadline::after($this->limits->connectMs);
        $now = Deadline::after(0);

        while (!$deadline->hasExpired())
        {
            if (!$this->wait(false, $now)[0])
            {
                return true;
            }

            if (!$this->receive())
            {
                return false;
            }

            while ($this->received->next() !== null);
        }

        return false;
    }

    private function open(): void
    {
        $context = stream_context_create(['socket' => ['tcp_nodelay' => true]]);
        $stream = @stream_socket_client($this->address, $code, $message, $this->limits->connectMs / 1000, STREAM_CLIENT_CONNECT | STREAM_CLIENT_PERSISTENT, $context);

        if ($stream === false)
        {
            $this->breaker->recordFailure();

            throw new ConnectionException("Cannot connect to {$this->endpoint->address}: $message ($code).");
        }

        stream_set_blocking($stream, false);
        stream_set_read_buffer($stream, 0);
        stream_set_chunk_size($stream, self::CHUNK_BYTES);
        $this->stream = $stream;
        $this->received->clear();
    }

    private function close(): void
    {
        if (is_resource($this->stream))
        {
            fclose($this->stream);
        }

        $this->stream = null;
        $this->received->clear();
    }
}
