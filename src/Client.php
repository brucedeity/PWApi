<?php

declare(strict_types=1);

namespace PWApi;

use PWApi\Exceptions\MarshalException;
use PWApi\Exceptions\ServerErrorException;
use PWApi\IO\Connection;
use PWApi\Marshal\CompactUINT;
use PWApi\Marshal\Marshaller;
use PWApi\Protocol\Protocol;

final class Client
{
    private const REQUEST_BIT = 0x80000000;
    private const MAX_XID = 0x7fffffff;
    private const XID_BYTES = 4;
    private const ERR_SUCCESS = 0;
    private const ERR_TOBECONTINUE = 1;

    public readonly Protocol $protocol;
    public readonly Marshaller $marshaller;
    private int $lastXid;

    public function __construct(private readonly Config $config)
    {
        $this->protocol = $config->protocol;
        $this->marshaller = new Marshaller($config->protocol);
        $this->lastXid = random_int(0, self::MAX_XID);
    }

    public function call(string $name, array $argument, ?string $daemon = null): array
    {
        $result = $this->callMany($name, [$argument], $daemon)[0];
        $this->requireSuccess($name, $result);

        return $result;
    }

    public function callMany(string $name, array $arguments, ?string $daemon = null): array
    {
        if ($arguments === [])
        {
            return [];
        }

        $call = $this->protocol->call($name);
        $frames = [];
        $indexes = [];

        foreach (array_values($arguments) as $index => $argument)
        {
            $this->lastXid = $this->lastXid === self::MAX_XID ? 0 : $this->lastXid + 1;
            $indexes[$this->lastXid] = $index;
            $frames[] = self::frame($name, $call->type, $call->maxSize, pack('N', $this->lastXid | self::REQUEST_BIT) . $this->marshaller->marshal($call->argument, $argument));
        }

        $match = static function (int $type, string $body) use ($call, $indexes): ?int
        {
            return $type === $call->type && strlen($body) >= self::XID_BYTES ? $indexes[unpack('N', $body)[1]] ?? null : null;
        };

        $answers = $this->connection($daemon ?? $call->daemon)->exchange($frames, $match);
        $results = [];

        foreach ($indexes as $index)
        {
            $results[] = $this->marshaller->unmarshal($call->result, substr($answers[$index], self::XID_BYTES));
        }

        return $results;
    }

    public function request(string $name, array $fields, string $reply, string $daemon, array $echoed = []): array
    {
        $frame = $this->messageFrame($name, $fields);
        $type = $this->protocol->message($reply)->type;
        $expected = array_intersect_key($fields, array_flip($echoed));
        $answer = [];

        $match = function (int $received, string $body) use ($type, $reply, $expected, &$answer): ?int
        {
            if ($received !== $type)
            {
                return null;
            }

            $answer = $this->marshaller->unmarshal($reply, $body);

            return array_intersect_key($answer, $expected) == $expected ? 0 : null;
        };

        $this->connection($daemon)->exchange([$frame], $match);
        $this->requireSuccess($name, $answer);

        return $answer;
    }

    public function send(string $name, array $fields, string $daemon): void
    {
        $this->connection($daemon)->send($this->messageFrame($name, $fields));
    }

    private function messageFrame(string $name, array $fields): string
    {
        $message = $this->protocol->message($name);

        return self::frame($name, $message->type, $message->maxSize, $this->marshaller->marshal($name, $fields));
    }

    private function connection(string $daemon): Connection
    {
        return Connection::to($this->config->endpoint($daemon), $this->config->limits);
    }

    private function requireSuccess(string $name, array $result): void
    {
        $retcode = $result['retcode'] ?? self::ERR_SUCCESS;

        if ($retcode !== self::ERR_SUCCESS && $retcode !== self::ERR_TOBECONTINUE)
        {
            throw new ServerErrorException($name, $retcode, $this->protocol->error($retcode));
        }
    }

    private static function frame(string $name, int $type, int $maxSize, string $body): string
    {
        $size = strlen($body);

        if ($size > $maxSize)
        {
            throw new MarshalException("$name has $size bytes, above the $maxSize accepted by the server.");
        }

        return CompactUINT::encode($type) . CompactUINT::encode($size) . $body;
    }
}
