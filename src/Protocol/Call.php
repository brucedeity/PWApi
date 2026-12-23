<?php

declare(strict_types=1);

namespace PWApi\Protocol;

final readonly class Call
{
    public function __construct(public string $name, public int $type, public int $maxSize, public string $argument, public string $result, public string $daemon)
    {
    }
}
