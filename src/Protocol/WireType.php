<?php

declare(strict_types=1);

namespace PWApi\Protocol;

final readonly class WireType
{
    private const LIST_SUFFIX = '[]';
    private const SCALARS =
    [
        'int8' => ['c', 1, -0x80, 0x7f],
        'uint8' => ['C', 1, 0, 0xff],
        'int16' => ['n', 2, -0x8000, 0x7fff],
        'uint16' => ['n', 2, 0, 0xffff],
        'int32' => ['N', 4, -0x80000000, 0x7fffffff],
        'uint32' => ['N', 4, 0, 0xffffffff],
        'int64' => ['J', 8, PHP_INT_MIN, PHP_INT_MAX],
        'bool' => ['C', 1, 0, 1],
        'float32' => ['G', 4, 0, 0],
        'float64' => ['E', 8, 0, 0],
    ];
    private const STRINGS = ['octets', 'text'];

    private function __construct(public string $name, public string $code, public int $size, public int $minimum, public int $maximum)
    {
    }

    public static function scalar(string $type): ?self
    {
        return isset(self::SCALARS[$type]) ? new self($type, ...self::SCALARS[$type]) : null;
    }

    public static function isString(string $type): bool
    {
        return in_array($type, self::STRINGS, true);
    }

    public static function isList(string $type): bool
    {
        return str_ends_with($type, self::LIST_SUFFIX);
    }

    public static function element(string $type): string
    {
        return substr($type, 0, -strlen(self::LIST_SUFFIX));
    }

    public static function structure(string $type): ?string
    {
        while (self::isList($type))
        {
            $type = self::element($type);
        }

        return isset(self::SCALARS[$type]) || self::isString($type) ? null : $type;
    }

    public function isFloat(): bool
    {
        return $this->name === 'float32' || $this->name === 'float64';
    }

    public function isBoolean(): bool
    {
        return $this->name === 'bool';
    }

    public function needsSign(): bool
    {
        return $this->name === 'int16' || $this->name === 'int32';
    }

    public function sign(int $value): int
    {
        return $value > $this->maximum ? $value - 2 * ($this->maximum + 1) : $value;
    }
}
