<?php

declare(strict_types=1);

namespace PWApi\Protocol;

interface ServerExtension
{
    public function register(ProtocolBuilder $protocol): void;

    public function operations(): array;
}
