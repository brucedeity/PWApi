<?php

declare(strict_types=1);

namespace PWApi\Protocol;

final readonly class Message
{
    public function __construct(public string $name, public int $type, public int $maxSize)
    {
    }
}
