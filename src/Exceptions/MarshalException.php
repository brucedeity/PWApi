<?php

declare(strict_types=1);

namespace PWApi\Exceptions;

final class MarshalException extends PWApiException
{
    public function within(string $parent): self
    {
        $separator = str_starts_with($this->message, '[') ? '' : '.';

        return new self($parent . $separator . $this->message);
    }
}
