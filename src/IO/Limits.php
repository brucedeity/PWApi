<?php

declare(strict_types=1);

namespace PWApi\IO;

use InvalidArgumentException;

final readonly class Limits
{
    public function __construct(public int $connectMs = 500, public int $responseMs = 5000, public int $pipeline = 32, public int $maxResponseBytes = 8388608, public int $breakerFailures = 5, public int $breakerSeconds = 2)
    {
        if (min($connectMs, $responseMs, $pipeline, $maxResponseBytes, $breakerFailures, $breakerSeconds) < 1)
        {
            throw new InvalidArgumentException('Every limit must be positive.');
        }
    }
}
