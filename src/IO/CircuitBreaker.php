<?php

declare(strict_types=1);

namespace PWApi\IO;

final readonly class CircuitBreaker
{
    private string $file;

    public function __construct(Endpoint $endpoint, private Limits $limits)
    {
        $this->file = sys_get_temp_dir() . '/pwapi-' . hash('xxh128', $endpoint->address) . '.failures';
    }

    public function allows(): bool
    {
        clearstatcache(true, $this->file);
        $state = @stat($this->file);

        if ($state === false || $state['size'] < $this->limits->breakerFailures)
        {
            return true;
        }

        if ($state['mtime'] + $this->limits->breakerSeconds > time())
        {
            return false;
        }

        return touch($this->file);
    }

    public function recordFailure(): void
    {
        file_put_contents($this->file, '.', FILE_APPEND);
    }

    public function recordSuccess(): void
    {
        if (is_file($this->file))
        {
            @unlink($this->file);
        }
    }
}
