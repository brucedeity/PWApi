<?php

declare(strict_types=1);

namespace PWApi\Tests;

use PWApi\PWApi;
use RuntimeException;

final class FakeDaemon
{
    private const RESPONSE_MS = 400;

    private mixed $process;
    public readonly string $address;

    public function __construct(string $behaviour)
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/Fixtures/daemon.php', $behaviour], [1 => ['pipe', 'w']], $pipes);

        if ($process === false)
        {
            throw new RuntimeException('The fake daemon did not start.');
        }

        $this->process = $process;
        $this->address = trim((string) fgets($pipes[1]));
    }

    public function api(array $limits = []): PWApi
    {
        $endpoints = ['gamedbd' => $this->address, 'gdeliveryd' => $this->address, 'gprovider' => $this->address];

        return PWApi::fromArray(['endpoints' => $endpoints, 'limits' => $limits + ['connectMs' => 300, 'responseMs' => self::RESPONSE_MS]]);
    }

    public function stop(): void
    {
        if (is_resource($this->process))
        {
            proc_terminate($this->process, 9);
            proc_close($this->process);
        }
    }

    public function __destruct()
    {
        $this->stop();
    }
}
