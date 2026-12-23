<?php

declare(strict_types=1);

namespace PWApi\Http;

final readonly class Response
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    private function __construct(public int $status, public string $body)
    {
    }

    public static function success(mixed $result): self
    {
        return new self(200, json_encode(['result' => $result], self::JSON_FLAGS));
    }

    public static function failure(int $status, string $message, ?int $retcode = null): self
    {
        $error = ['message' => $message];

        if ($retcode !== null)
        {
            $error['retcode'] = $retcode;
        }

        return new self($status, json_encode(['error' => $error], self::JSON_FLAGS));
    }

    public function emit(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo $this->body;
    }
}
