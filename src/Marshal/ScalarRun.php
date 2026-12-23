<?php

declare(strict_types=1);

namespace PWApi\Marshal;

use PWApi\Exceptions\MarshalException;
use PWApi\Protocol\WireType;

final readonly class ScalarRun
{
    private string $readFormat;
    private int $size;
    private array $signed;
    private array $booleans;

    public function __construct(private array $types)
    {
        $formats = [];
        $size = 0;

        foreach ($types as $name => $type)
        {
            $formats[] = $type->code . $name;
            $size += $type->size;
        }

        $this->readFormat = implode('/', $formats);
        $this->size = $size;
        $this->signed = array_filter($types, static fn(WireType $type): bool => $type->needsSign());
        $this->booleans = array_filter($types, static fn(WireType $type): bool => $type->isBoolean());
    }

    public function read(string $bytes, int &$offset): array
    {
        self::requireBytes($this->size, $bytes, $offset);
        $values = unpack($this->readFormat, $bytes, $offset);
        $offset += $this->size;

        foreach ($this->signed as $name => $type)
        {
            $values[$name] = $type->sign($values[$name]);
        }

        foreach ($this->booleans as $name => $type)
        {
            $values[$name] = $values[$name] !== 0;
        }

        return $values;
    }

    public function write(array $value): string
    {
        $bytes = '';

        foreach ($this->types as $name => $type)
        {
            try
            {
                $bytes .= self::writeScalar($type, $value[$name]);
            }
            catch (MarshalException $exception)
            {
                throw $exception->within($name);
            }
        }

        return $bytes;
    }

    public static function readList(WireType $type, int $count, string $bytes, int &$offset): array
    {
        if ($count === 0)
        {
            return [];
        }

        self::requireBytes($count * $type->size, $bytes, $offset);
        $values = array_values(unpack($type->code . $count, $bytes, $offset));
        $offset += $count * $type->size;

        return match (true)
        {
            $type->needsSign() => array_map($type->sign(...), $values),
            $type->isBoolean() => array_map(static fn(int $value): bool => $value !== 0, $values),
            default => $values,
        };
    }

    public static function writeScalar(WireType $type, mixed $value): string
    {
        if ($type->isFloat() && (is_float($value) || is_int($value)))
        {
            return pack($type->code, $value);
        }

        if ($type->isBoolean() && is_bool($value))
        {
            return $value ? "\x01" : "\x00";
        }

        if ($type->isFloat() || $type->isBoolean() || !is_int($value))
        {
            throw new MarshalException(sprintf('expected %s, got %s.', $type->name, get_debug_type($value)));
        }

        if ($value < $type->minimum || $value > $type->maximum)
        {
            throw new MarshalException("$value does not fit in $type->name.");
        }

        return pack($type->code, $value);
    }

    private static function requireBytes(int $size, string $bytes, int $offset): void
    {
        $available = strlen($bytes) - $offset;

        if ($size > $available)
        {
            throw new MarshalException("the packet ended: $size bytes needed, $available available.");
        }
    }
}
