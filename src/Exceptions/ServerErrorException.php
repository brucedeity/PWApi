<?php

declare(strict_types=1);

namespace PWApi\Exceptions;

final class ServerErrorException extends PWApiException
{
    public function __construct(string $packet, public readonly int $retcode, public readonly string $error)
    {
        parent::__construct("$packet failed with $error ($retcode).", $retcode);
    }
}
