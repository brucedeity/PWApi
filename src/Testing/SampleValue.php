<?php

declare(strict_types=1);

namespace PWApi\Testing;

use PWApi\Protocol\Field;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\WireType;

final class SampleValue
{
    private const FLOATS = [0.0, 1.5, -1024.25, 0.0999755859375, 16777216.0];
    private const TEXTS = ['', 'Bruce', 'Ação', '角色', "\u{1F600}"];
    private const OCTET_SIZES = [0, 1, 4, 130];
    private const VERSION_FIELD = 'version';
    private const MULTIPLIER = 1664525;
    private const INCREMENT = 1013904223;

    private int $state;

    private function __construct(private readonly Protocol $protocol, string $seed)
    {
        $this->state = crc32($seed);
    }

    public static function of(Protocol $protocol, string $structure): array
    {
        return (new self($protocol, $structure))->structure($structure);
    }

    private function structure(string $structure): array
    {
        $value = [];

        foreach ($this->protocol->fields($structure) as $field)
        {
            $value[$field->name] = $this->field($field);
        }

        return $value;
    }

    private function field(Field $field): mixed
    {
        if ($field->name === self::VERSION_FIELD && $field->type === 'int8')
        {
            return 1;
        }

        return $this->value($field->type);
    }

    private function value(string $type): mixed
    {
        $scalar = WireType::scalar($type);

        return match (true)
        {
            WireType::isList($type) => $this->list(WireType::element($type)),
            $type === 'text' => self::TEXTS[$this->next(count(self::TEXTS))],
            $type === 'octets' => str_repeat(sprintf('%02x', $this->next(0x100)), self::OCTET_SIZES[$this->next(count(self::OCTET_SIZES))]),
            $scalar === null => $this->structure($type),
            $scalar->isFloat() => self::FLOATS[$this->next(count(self::FLOATS))],
            $scalar->isBoolean() => $this->next(2) === 1,
            $type === 'int64' => $this->next(0x7fffffff) * $this->next(0x7fffffff) * ($this->next(2) === 1 ? 1 : -1),
            default => $scalar->minimum + $this->next($scalar->maximum - $scalar->minimum + 1),
        };
    }

    private function list(string $element): array
    {
        $items = [];

        for ($count = $this->next(3); $count > 0; $count--)
        {
            $item = $this->value($element);
            $key = is_array($item) ? $item['first'] ?? count($items) : $item;
            $items[is_int($key) || is_string($key) ? $key : count($items)] = $item;
        }

        ksort($items);

        return array_values($items);
    }

    private function next(int $limit): int
    {
        $this->state = ($this->state * self::MULTIPLIER + self::INCREMENT) & 0xffffffff;

        return (($this->state >> 3) * $limit) >> 29;
    }
}
