<?php

declare(strict_types=1);

namespace PWApi;

use InvalidArgumentException;
use PWApi\IO\Endpoint;
use PWApi\IO\Limits;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\ServerExtension;
use PWApi\Protocol\ServerVersion;

final readonly class Config
{
    private const KEYS = ['protocols_version', 'extensions', 'endpoints', 'limits'];

    public function __construct(public Protocol $protocol, public array $extensions, public array $endpoints, public Limits $limits)
    {
    }

    public static function fromArray(array $settings): self
    {
        $unknown = array_diff(array_keys($settings), self::KEYS);

        if ($unknown !== [])
        {
            throw new InvalidArgumentException('Unknown settings: ' . implode(', ', $unknown) . '.');
        }

        $extensions = array_map(self::extension(...), $settings['extensions'] ?? []);
        $endpoints = array_map(Endpoint::parse(...), $settings['endpoints'] ?? throw new InvalidArgumentException('The endpoints are missing.'));

        return new self(new Protocol(new ServerVersion($settings['protocols_version'] ?? ServerVersion::LAST_OFFICIAL_BUILD), ...$extensions), $extensions, $endpoints, new Limits(...$settings['limits'] ?? []));
    }

    public function endpoint(string $daemon): Endpoint
    {
        return $this->endpoints[$daemon] ?? throw new InvalidArgumentException("The endpoint of $daemon is not configured.");
    }

    private static function extension(string $class): ServerExtension
    {
        if (!is_a($class, ServerExtension::class, true))
        {
            throw new InvalidArgumentException("$class is not a server extension.");
        }

        return new $class();
    }
}
