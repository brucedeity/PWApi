<?php

declare(strict_types=1);

namespace PWApi\IO;

final readonly class Deadline
{
    private const NANOSECONDS_PER_MILLISECOND = 1000000;
    private const NANOSECONDS_PER_SECOND = 1000000000;
    private const NANOSECONDS_PER_MICROSECOND = 1000;

    private function __construct(private int $expiresAt)
    {
    }

    public static function after(int $milliseconds): self
    {
        return new self(hrtime(true) + $milliseconds * self::NANOSECONDS_PER_MILLISECOND);
    }

    public function hasExpired(): bool
    {
        return hrtime(true) >= $this->expiresAt;
    }

    public function remaining(): array
    {
        $remaining = max(0, $this->expiresAt - hrtime(true));

        return [intdiv($remaining, self::NANOSECONDS_PER_SECOND), intdiv($remaining % self::NANOSECONDS_PER_SECOND, self::NANOSECONDS_PER_MICROSECOND)];
    }
}
