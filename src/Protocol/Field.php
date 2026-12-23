<?php

declare(strict_types=1);

namespace PWApi\Protocol;

final readonly class Field
{
    public function __construct(public string $name, public string $type, public int $since = 0, public int $until = 0, public int $default = 0)
    {
    }

    public static function fromCatalog(array $row): self
    {
        return new self(...$row);
    }

    public function toCatalog(): array
    {
        return [$this->name, $this->type, $this->since, $this->until, $this->default];
    }

    public function existsAt(int $build): bool
    {
        return $build >= $this->since && ($this->until === 0 || $build < $this->until);
    }
}
