<?php

declare(strict_types=1);

namespace PWApi\Protocol;

use PWApi\Exceptions\ProtocolException;

final readonly class Protocol
{
    private array $catalog;

    public function __construct(public ServerVersion $version, ServerExtension ...$extensions)
    {
        if (!$version->isOfficial() && $extensions === [])
        {
            throw new ProtocolException(sprintf('protocols_version %d is not official: keep %d when the server still speaks the official protocol, or register the extension that describes it.', $version->build, ServerVersion::LAST_OFFICIAL_BUILD));
        }

        $builder = new ProtocolBuilder($version, require __DIR__ . '/../../data/protocol.php');

        foreach ($extensions as $extension)
        {
            $extension->register($builder);
        }

        $this->catalog = $builder->build();
    }

    public function call(string $name): Call
    {
        $call = $this->catalog['calls'][$name] ?? throw new ProtocolException("The call $name does not exist.");

        return new Call($name, $call['type'], $call['max_size'], $call['argument'], $call['result'], $call['daemon']);
    }

    public function message(string $name): Message
    {
        $message = $this->catalog['messages'][$name] ?? throw new ProtocolException("The message $name does not exist.");

        return new Message($name, $message['type'], $message['max_size']);
    }

    public function fields(string $structure): array
    {
        $rows = $this->catalog['structures'][$structure] ?? $this->catalog['messages'][$structure]['fields'] ?? throw new ProtocolException("The structure $structure does not exist.");
        $fields = [];

        foreach ($rows as $row)
        {
            $field = Field::fromCatalog($row);

            if ($field->existsAt($this->version->build))
            {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    public function error(int $code): string
    {
        return $this->catalog['errors'][$code] ?? 'ERR_UNKNOWN';
    }

    public function calls(): array
    {
        return array_keys($this->catalog['calls']);
    }

    public function messages(): array
    {
        return array_keys($this->catalog['messages']);
    }

    public function structures(): array
    {
        return array_keys($this->catalog['structures']);
    }
}
