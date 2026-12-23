<?php

declare(strict_types=1);

namespace PWApi\Marshal;

use PWApi\Exceptions\MarshalException;
use PWApi\Protocol\Field;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\WireType;

final class Marshaller
{
    private array $layouts = [];

    public function __construct(private readonly Protocol $protocol)
    {
    }

    public function marshal(string $type, mixed $value): string
    {
        return $this->write($type, $value);
    }

    public function unmarshal(string $type, string $bytes): mixed
    {
        $offset = 0;
        $value = $this->read($type, $bytes, $offset);
        $remaining = strlen($bytes) - $offset;

        if ($remaining > 0)
        {
            throw new MarshalException("$type left $remaining unread bytes: the server does not match protocols_version {$this->protocol->version->build} and its extensions.");
        }

        return $value;
    }

    public function defaults(string $type): array
    {
        $value = [];

        foreach ($this->protocol->fields($type) as $field)
        {
            $value[$field->name] = $this->defaultOf($field);
        }

        return $value;
    }

    private function defaultOf(Field $field): mixed
    {
        $scalar = WireType::scalar($field->type);

        return match (true)
        {
            WireType::isList($field->type) => [],
            WireType::isString($field->type) => '',
            $scalar === null => $this->defaults($field->type),
            $scalar->isFloat() => (float) $field->default,
            $scalar->isBoolean() => $field->default !== 0,
            default => $field->default,
        };
    }

    private function layout(string $structure): Layout
    {
        return $this->layouts[$structure] ??= new Layout($this->protocol->fields($structure));
    }

    private function read(string $type, string $bytes, int &$offset): mixed
    {
        if (WireType::isList($type))
        {
            return $this->readList(WireType::element($type), $bytes, $offset);
        }

        if (WireType::isString($type))
        {
            $octets = $this->readOctets($bytes, $offset);

            return $type === 'text' ? Text::decode($octets) : bin2hex($octets);
        }

        $value = [];

        foreach ($this->layout($type)->steps as $step)
        {
            if ($step instanceof ScalarRun)
            {
                $value += $step->read($bytes, $offset);
                continue;
            }

            try
            {
                $value[$step->name] = $this->read($step->type, $bytes, $offset);
            }
            catch (MarshalException $exception)
            {
                throw $exception->within($step->name);
            }
        }

        return $value;
    }

    private function readList(string $element, string $bytes, int &$offset): array
    {
        $count = $this->readCount($bytes, $offset);
        $scalar = WireType::scalar($element);

        if ($scalar !== null)
        {
            return ScalarRun::readList($scalar, $count, $bytes, $offset);
        }

        if ($count > strlen($bytes) - $offset)
        {
            throw new MarshalException("the list announces $count items, more than the bytes received.");
        }

        $items = [];

        for ($index = 0; $index < $count; $index++)
        {
            try
            {
                $items[] = $this->read($element, $bytes, $offset);
            }
            catch (MarshalException $exception)
            {
                throw $exception->within("[$index]");
            }
        }

        return $items;
    }

    private function readOctets(string $bytes, int &$offset): string
    {
        $size = $this->readCount($bytes, $offset);

        if ($size > strlen($bytes) - $offset)
        {
            throw new MarshalException("the field announces $size bytes, more than the bytes received.");
        }

        $octets = substr($bytes, $offset, $size);
        $offset += $size;

        return $octets;
    }

    private function readCount(string $bytes, int &$offset): int
    {
        return CompactUINT::decode($bytes, $offset) ?? throw new MarshalException('the packet ended before a size.');
    }

    private function write(string $type, mixed $value): string
    {
        if (WireType::isString($type))
        {
            $octets = $type === 'text' ? Text::encode($value) : self::octets($value);

            return CompactUINT::encode(strlen($octets)) . $octets;
        }

        if (!is_array($value))
        {
            throw new MarshalException(sprintf('expected %s, got %s.', $type, get_debug_type($value)));
        }

        if (WireType::isList($type))
        {
            return $this->writeList(WireType::element($type), $value);
        }

        return $this->writeStructure($type, $value);
    }

    private function writeStructure(string $type, array $value): string
    {
        $layout = $this->layout($type);
        $layout->requireFields($type, $value);
        $bytes = '';

        foreach ($layout->steps as $step)
        {
            if ($step instanceof ScalarRun)
            {
                $bytes .= $step->write($value);
                continue;
            }

            try
            {
                $bytes .= $this->write($step->type, $value[$step->name]);
            }
            catch (MarshalException $exception)
            {
                throw $exception->within($step->name);
            }
        }

        return $bytes;
    }

    private function writeList(string $element, array $items): string
    {
        if (!array_is_list($items))
        {
            throw new MarshalException("expected a list of $element.");
        }

        $bytes = CompactUINT::encode(count($items));
        $scalar = WireType::scalar($element);

        foreach ($items as $index => $item)
        {
            try
            {
                $bytes .= $scalar === null ? $this->write($element, $item) : ScalarRun::writeScalar($scalar, $item);
            }
            catch (MarshalException $exception)
            {
                throw $exception->within("[$index]");
            }
        }

        return $bytes;
    }

    private static function octets(mixed $value): string
    {
        if (!is_string($value) || strlen($value) % 2 !== 0 || ($value !== '' && !ctype_xdigit($value)))
        {
            throw new MarshalException('expected octets as hexadecimal.');
        }

        return (string) hex2bin($value);
    }
}
