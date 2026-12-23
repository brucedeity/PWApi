<?php

declare(strict_types=1);

namespace PWApi\Marshal;

use PWApi\Exceptions\MarshalException;
use PWApi\Protocol\WireType;

final readonly class Layout
{
    public array $steps;
    private array $names;

    public function __construct(array $fields)
    {
        $steps = [];
        $run = [];
        $names = [];

        foreach ($fields as $field)
        {
            $names[$field->name] = true;
            $scalar = WireType::scalar($field->type);

            if ($scalar !== null)
            {
                $run[$field->name] = $scalar;
                continue;
            }

            if ($run !== [])
            {
                $steps[] = new ScalarRun($run);
                $run = [];
            }

            $steps[] = $field;
        }

        if ($run !== [])
        {
            $steps[] = new ScalarRun($run);
        }

        $this->steps = $steps;
        $this->names = $names;
    }

    public function requireFields(string $structure, array $value): void
    {
        $missing = array_keys(array_diff_key($this->names, $value));
        $unknown = array_keys(array_diff_key($value, $this->names));

        if ($missing !== [])
        {
            throw new MarshalException("$structure needs the fields " . implode(', ', $missing) . '.');
        }

        if ($unknown !== [])
        {
            throw new MarshalException("$structure does not have the fields " . implode(', ', $unknown) . '.');
        }
    }
}
