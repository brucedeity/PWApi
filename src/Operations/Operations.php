<?php

declare(strict_types=1);

namespace PWApi\Operations;

use PWApi\Client;

abstract class Operations
{
    public function __construct(protected readonly Client $client)
    {
    }

    protected function call(string $name, array $values): array
    {
        return $this->client->call($name, $this->fields($this->client->protocol->call($name)->argument, $values));
    }

    protected function request(string $name, array $values, string $daemon, array $echoed): array
    {
        return $this->client->request($name, $this->fields($name, $values), "{$name}_Re", $daemon, $echoed);
    }

    protected function send(string $name, array $values, string $daemon): void
    {
        $this->client->send($name, $this->fields($name, $values), $daemon);
    }

    protected function fields(string $structure, array $values): array
    {
        return array_replace($this->client->marshaller->defaults($structure), $values);
    }
}
