<?php

declare(strict_types=1);

namespace PWApi\IO;

use InvalidArgumentException;

final readonly class Endpoint
{
    public string $address;

    public function __construct(string $ip, int $port)
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false)
        {
            throw new InvalidArgumentException("$ip is not an IP address. Host names are refused because resolving them has no time limit.");
        }

        if ($port < 1 || $port > 0xffff)
        {
            throw new InvalidArgumentException("$port is not a port.");
        }

        $this->address = str_contains($ip, ':') ? "[$ip]:$port" : "$ip:$port";
    }

    public static function parse(string $address): self
    {
        if (preg_match('/^\[?([0-9a-fA-F.:]+?)\]?:(\d+)$/D', $address, $match) !== 1)
        {
            throw new InvalidArgumentException("$address is not in the form ip:port.");
        }

        return new self($match[1], (int) $match[2]);
    }
}
