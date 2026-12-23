<?php

declare(strict_types=1);

namespace PWApi\Marshal;

use InvalidArgumentException;

final class CompactUINT
{
    private const MAX_VALUE = 0xffffffff;

    public static function encode(int $value): string
    {
        return match (true)
        {
            $value < 0 || $value > self::MAX_VALUE => throw new InvalidArgumentException("CompactUINT cannot hold $value."),
            $value < 0x80 => chr($value),
            $value < 0x4000 => pack('n', $value | 0x8000),
            $value < 0x20000000 => pack('N', $value | 0xc0000000),
            default => "\xe0" . pack('N', $value),
        };
    }

    public static function decode(string $bytes, int &$offset): ?int
    {
        $available = strlen($bytes) - $offset;

        if ($available < 1)
        {
            return null;
        }

        $first = ord($bytes[$offset]);
        $size = self::size($first);

        if ($available < $size)
        {
            return null;
        }

        $start = $offset;
        $offset += $size;

        return match ($size)
        {
            1 => $first,
            2 => unpack('n', $bytes, $start)[1] & 0x3fff,
            4 => unpack('N', $bytes, $start)[1] & 0x1fffffff,
            5 => unpack('N', $bytes, $start + 1)[1],
        };
    }

    private static function size(int $first): int
    {
        return match (true)
        {
            $first < 0x80 => 1,
            $first < 0xc0 => 2,
            $first < 0xe0 => 4,
            default => 5,
        };
    }
}
