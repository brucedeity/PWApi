<?php

declare(strict_types=1);

namespace PWApi\Http;

use InvalidArgumentException;
use JsonException;
use PWApi\Exceptions\ConnectionException;
use PWApi\Exceptions\MarshalException;
use PWApi\Exceptions\NoResponseException;
use PWApi\Exceptions\ProtocolException;
use PWApi\Exceptions\ServerErrorException;
use PWApi\PWApi;
use ReflectionException;
use ReflectionMethod;
use TypeError;

final readonly class Gateway
{
    private const MAX_BODY_BYTES = 8388608;
    private const MAX_JSON_DEPTH = 32;
    private const MINIMUM_TOKEN_LENGTH = 32;
    private const RPC_GROUP = 'rpc';

    public function __construct(private PWApi $api, private array $tokens)
    {
        foreach (array_keys($tokens) as $token)
        {
            if (strlen((string) $token) < self::MINIMUM_TOKEN_LENGTH)
            {
                throw new InvalidArgumentException(sprintf('Every token needs at least %d characters.', self::MINIMUM_TOKEN_LENGTH));
            }
        }
    }

    public function handle(string $method, string $path, string $authorization, string $body): Response
    {
        try
        {
            return Response::success($this->dispatch($method, $path, $authorization, $body));
        }
        catch (HttpException $exception)
        {
            return Response::failure($exception->status, $exception->getMessage());
        }
        catch (ServerErrorException $exception)
        {
            return Response::failure(422, $exception->getMessage(), $exception->retcode);
        }
        catch (MarshalException | ProtocolException | InvalidArgumentException $exception)
        {
            return Response::failure(400, $exception->getMessage());
        }
        catch (ConnectionException $exception)
        {
            return Response::failure(503, $exception->getMessage());
        }
        catch (NoResponseException $exception)
        {
            return Response::failure(504, $exception->getMessage());
        }
    }

    private function dispatch(string $method, string $path, string $authorization, string $body): mixed
    {
        $permissions = $this->permissions($authorization);

        if ($method !== 'POST')
        {
            throw new HttpException(405, 'Use POST.');
        }

        if (preg_match('~^/(\w+)/(\w+)$~D', $path, $match) !== 1)
        {
            throw new HttpException(404, 'Use /group/operation.');
        }

        [, $group, $operation] = $match;

        if (array_intersect(['*', "$group/*", "$group/$operation"], $permissions) === [])
        {
            throw new HttpException(403, "The token cannot use $group/$operation.");
        }

        $arguments = self::arguments($body);

        if ($group === self::RPC_GROUP)
        {
            return $this->api->client->call($operation, $arguments);
        }

        return $this->invoke($group, $operation, $arguments);
    }

    private function invoke(string $group, string $operation, array $arguments): mixed
    {
        $target = $this->api->operations($group);
        $method = self::operation($target, $operation);
        $names = array_column($method->getParameters(), 'name');
        $unknown = array_diff(array_keys($arguments), $names);

        if ($unknown !== [])
        {
            throw new HttpException(400, "$group/$operation does not accept " . implode(', ', $unknown) . '.');
        }

        foreach ($method->getParameters() as $parameter)
        {
            if (!$parameter->isOptional() && !array_key_exists($parameter->name, $arguments))
            {
                throw new HttpException(400, "$group/$operation needs $parameter->name.");
            }
        }

        try
        {
            return $method->invokeArgs($target, $arguments);
        }
        catch (TypeError $error)
        {
            throw new HttpException(400, preg_replace('/, called in .*$/s', '', $error->getMessage()));
        }
    }

    private static function operation(object $target, string $operation): ReflectionMethod
    {
        try
        {
            $method = new ReflectionMethod($target, $operation);
        }
        catch (ReflectionException)
        {
            throw new HttpException(404, "The operation $operation does not exist.");
        }

        if (!$method->isPublic() || $method->isStatic() || $method->isConstructor() || $method->name !== $operation)
        {
            throw new HttpException(404, "The operation $operation does not exist.");
        }

        return $method;
    }

    private function permissions(string $authorization): array
    {
        $received = hash('sha256', $authorization);
        $permissions = null;

        foreach ($this->tokens as $token => $allowed)
        {
            if (hash_equals(hash('sha256', "Bearer $token"), $received))
            {
                $permissions = $allowed;
            }
        }

        return $permissions ?? throw new HttpException(401, 'The token is missing or invalid.');
    }

    private static function arguments(string $body): array
    {
        if (strlen($body) > self::MAX_BODY_BYTES)
        {
            throw new HttpException(413, 'The body is too large.');
        }

        if ($body === '')
        {
            return [];
        }

        try
        {
            $arguments = json_decode($body, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception)
        {
            throw new HttpException(400, 'Invalid JSON: ' . $exception->getMessage() . '.');
        }

        if (!is_array($arguments) || ($arguments !== [] && array_is_list($arguments)))
        {
            throw new HttpException(400, 'The body must be a JSON object.');
        }

        return $arguments;
    }
}
