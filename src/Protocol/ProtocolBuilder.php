<?php

declare(strict_types=1);

namespace PWApi\Protocol;

use PWApi\Exceptions\ProtocolException;

final class ProtocolBuilder
{
    private array $changed = [];

    public function __construct(public readonly ServerVersion $version, private array $catalog)
    {
    }

    public function addStructure(string $name, Field ...$fields): self
    {
        if (isset($this->catalog['structures'][$name]) || isset($this->catalog['messages'][$name]))
        {
            throw new ProtocolException("$name is already defined.");
        }

        $this->catalog['structures'][$name] = self::rows($fields);
        $this->changed[$name] = true;

        return $this;
    }

    public function addField(string $owner, Field $field, ?string $after = null): self
    {
        $fields = $this->fields($owner);
        $position = $after === null ? count($fields) : $this->position($owner, $fields, $after) + 1;
        array_splice($fields, $position, 0, [$field->toCatalog()]);
        $this->store($owner, $fields);

        return $this;
    }

    public function replaceField(string $owner, string $name, Field $field): self
    {
        $fields = $this->fields($owner);
        $fields[$this->position($owner, $fields, $name)] = $field->toCatalog();
        $this->store($owner, $fields);

        return $this;
    }

    public function removeField(string $owner, string $name): self
    {
        $fields = $this->fields($owner);
        array_splice($fields, $this->position($owner, $fields, $name), 1);
        $this->store($owner, $fields);

        return $this;
    }

    public function addCall(Call $call): self
    {
        $this->requireNewPacket($call->name, $call->type);

        return $this->storeCall($call);
    }

    public function replaceCall(Call $call): self
    {
        if (!isset($this->catalog['calls'][$call->name]))
        {
            throw new ProtocolException("$call->name is not a call.");
        }

        unset($this->catalog['calls'][$call->name]);
        $this->requireNewPacket($call->name, $call->type);

        return $this->storeCall($call);
    }

    public function addMessage(Message $message, Field ...$fields): self
    {
        $this->requireNewPacket($message->name, $message->type);

        if (isset($this->catalog['structures'][$message->name]))
        {
            throw new ProtocolException("$message->name is already defined.");
        }

        $this->catalog['messages'][$message->name] = ['type' => $message->type, 'max_size' => $message->maxSize, 'fields' => self::rows($fields)];
        $this->changed[$message->name] = true;

        return $this;
    }

    public function setMaxSize(string $packet, int $maxSize): self
    {
        $this->catalog[$this->packetSection($packet)][$packet]['max_size'] = $maxSize;

        return $this;
    }

    public function addError(int $code, string $name): self
    {
        if (isset($this->catalog['errors'][$code]))
        {
            throw new ProtocolException("Error $code is already {$this->catalog['errors'][$code]}.");
        }

        $this->catalog['errors'][$code] = $name;

        return $this;
    }

    public function build(): array
    {
        foreach (array_keys($this->changed) as $name)
        {
            $this->validate((string) $name, []);
        }

        return $this->catalog;
    }

    private function storeCall(Call $call): self
    {
        foreach ([$call->argument, $call->result] as $type)
        {
            $structure = WireType::structure($type);

            if ($structure !== null)
            {
                $this->changed[$structure] = true;
            }
        }

        $this->catalog['calls'][$call->name] = ['type' => $call->type, 'max_size' => $call->maxSize, 'argument' => $call->argument, 'result' => $call->result, 'daemon' => $call->daemon];

        return $this;
    }

    private function requireNewPacket(string $name, int $type): void
    {
        foreach (['calls', 'messages'] as $section)
        {
            if (isset($this->catalog[$section][$name]))
            {
                throw new ProtocolException("The packet $name is already defined.");
            }

            $owner = array_search($type, array_column($this->catalog[$section], 'type'), true);

            if ($owner !== false)
            {
                throw new ProtocolException(sprintf('Packet type %d of %s already belongs to %s.', $type, $name, array_keys($this->catalog[$section])[$owner]));
            }
        }
    }

    private function packetSection(string $packet): string
    {
        foreach (['calls', 'messages'] as $section)
        {
            if (isset($this->catalog[$section][$packet]))
            {
                return $section;
            }
        }

        throw new ProtocolException("The packet $packet does not exist.");
    }

    private function fields(string $owner): array
    {
        return $this->catalog['structures'][$owner] ?? $this->catalog['messages'][$owner]['fields'] ?? throw new ProtocolException("The structure $owner does not exist.");
    }

    private function store(string $owner, array $fields): void
    {
        $this->changed[$owner] = true;

        if (isset($this->catalog['structures'][$owner]))
        {
            $this->catalog['structures'][$owner] = $fields;

            return;
        }

        $this->catalog['messages'][$owner]['fields'] = $fields;
    }

    private function position(string $owner, array $fields, string $name): int
    {
        foreach ($fields as $position => $row)
        {
            $field = Field::fromCatalog($row);

            if ($field->name === $name && $field->existsAt($this->version->build))
            {
                return $position;
            }
        }

        throw new ProtocolException("$owner has no field $name in protocols_version {$this->version->build}.");
    }

    private function validate(string $owner, array $parents): void
    {
        if (isset($parents[$owner]))
        {
            throw new ProtocolException("$owner contains itself.");
        }

        $parents[$owner] = true;
        $names = [];

        foreach ($this->fields($owner) as $row)
        {
            $field = Field::fromCatalog($row);

            if (!$field->existsAt($this->version->build))
            {
                continue;
            }

            if (preg_match('/^[A-Za-z_]\w*$/', $field->name) !== 1 || isset($names[$field->name]))
            {
                throw new ProtocolException("$owner has an invalid or repeated field $field->name.");
            }

            $names[$field->name] = true;
            $structure = WireType::structure($field->type);

            if ($structure !== null)
            {
                $this->validate($structure, $parents);
            }
        }
    }

    private static function rows(array $fields): array
    {
        return array_map(static fn(Field $field): array => $field->toCatalog(), $fields);
    }
}
