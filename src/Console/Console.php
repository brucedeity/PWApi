<?php

declare(strict_types=1);

namespace PWApi\Console;

use InvalidArgumentException;
use PWApi\Exceptions\PWApiException;
use PWApi\Marshal\Marshaller;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\ServerVersion;

final class Console
{
    private const USAGE = <<<'TEXT'
        Usage: pwapi <command> [arguments] [--version=156] [--extension=Class]...

          describe <structure, call or message>   prints the layout used on the wire
          decode <structure> <hexadecimal>        decodes captured bytes and proves they are written back identically
          list                                    prints how many packets the protocol has

        TEXT;

    public function run(array $arguments): int
    {
        try
        {
            [$words, $protocol] = self::parse($arguments);

            echo match ($words[0] ?? '')
            {
                'describe' => self::describe($protocol, $words[1] ?? throw new InvalidArgumentException(self::USAGE)),
                'decode' => self::decode($protocol, $words[1] ?? '', $words[2] ?? throw new InvalidArgumentException(self::USAGE)),
                'list' => self::list($protocol),
                default => throw new InvalidArgumentException(self::USAGE),
            };

            return 0;
        }
        catch (PWApiException | InvalidArgumentException $exception)
        {
            fwrite(STDERR, $exception->getMessage() . "\n");

            return 1;
        }
    }

    private static function parse(array $arguments): array
    {
        $words = [];
        $build = ServerVersion::LAST_OFFICIAL_BUILD;
        $extensions = [];

        foreach ($arguments as $argument)
        {
            if (preg_match('/^--version=(\d+)$/D', $argument, $match) === 1)
            {
                $build = (int) $match[1];
            }
            elseif (preg_match('/^--extension=(.+)$/D', $argument, $match) === 1)
            {
                $class = $match[1];
                $extensions[] = class_exists($class) ? new $class() : throw new InvalidArgumentException("The class $class does not exist.");
            }
            elseif (str_starts_with($argument, '--'))
            {
                throw new InvalidArgumentException("Unknown option $argument.");
            }
            else
            {
                $words[] = $argument;
            }
        }

        return [$words, new Protocol(new ServerVersion($build), ...$extensions)];
    }

    private static function describe(Protocol $protocol, string $name): string
    {
        if (in_array($name, $protocol->calls(), true))
        {
            $call = $protocol->call($name);

            return "call $name type=$call->type max_size=$call->maxSize daemon=$call->daemon\n  argument $call->argument\n  result $call->result\n";
        }

        $text = in_array($name, $protocol->messages(), true) ? "message $name type={$protocol->message($name)->type} max_size={$protocol->message($name)->maxSize}\n" : "structure $name\n";

        foreach ($protocol->fields($name) as $field)
        {
            $text .= "  $field->type $field->name\n";
        }

        return $text;
    }

    private static function decode(Protocol $protocol, string $structure, string $hexadecimal): string
    {
        if (!ctype_xdigit($hexadecimal) || strlen($hexadecimal) % 2 !== 0)
        {
            throw new InvalidArgumentException('The bytes must be hexadecimal.');
        }

        $marshaller = new Marshaller($protocol);
        $bytes = (string) hex2bin($hexadecimal);
        $value = $marshaller->unmarshal($structure, $bytes);

        if ($marshaller->marshal($structure, $value) !== $bytes)
        {
            throw new InvalidArgumentException("$structure was read but is not written back identically.");
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    private static function list(Protocol $protocol): string
    {
        return sprintf("protocols_version %d (client %s): %d calls, %d messages, %d structures\n", $protocol->version->build, $protocol->version->client(), count($protocol->calls()), count($protocol->messages()), count($protocol->structures()));
    }
}
