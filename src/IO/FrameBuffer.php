<?php

declare(strict_types=1);

namespace PWApi\IO;

use PWApi\Exceptions\NoResponseException;
use PWApi\Marshal\CompactUINT;

final class FrameBuffer
{
    private string $bytes = '';
    private int $offset = 0;

    public function __construct(private readonly int $maxFrameBytes)
    {
    }

    public function append(string $bytes): void
    {
        if ($this->offset > 0)
        {
            $this->bytes = substr($this->bytes, $this->offset);
            $this->offset = 0;
        }

        $this->bytes .= $bytes;
    }

    public function next(): ?array
    {
        $offset = $this->offset;
        $type = CompactUINT::decode($this->bytes, $offset);
        $size = $type === null ? null : CompactUINT::decode($this->bytes, $offset);

        if ($size === null)
        {
            return null;
        }

        if ($size > $this->maxFrameBytes)
        {
            throw new NoResponseException("The server announced a packet of $size bytes, above the limit of $this->maxFrameBytes.");
        }

        if (strlen($this->bytes) - $offset < $size)
        {
            return null;
        }

        $this->offset = $offset + $size;

        return [$type, substr($this->bytes, $offset, $size)];
    }

    public function isEmpty(): bool
    {
        return $this->offset === strlen($this->bytes);
    }

    public function clear(): void
    {
        $this->bytes = '';
        $this->offset = 0;
    }
}
