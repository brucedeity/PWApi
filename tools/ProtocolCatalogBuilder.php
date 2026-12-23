<?php

declare(strict_types=1);

namespace PWApi\Tools;

use PWApi\Protocol\ServerVersion;
use RuntimeException;

final class ProtocolCatalogBuilder
{
    private const SCALARS = ['char' => 'int8', 'unsigned char' => 'uint8', 'bool' => 'bool', 'short' => 'int16', 'unsigned short' => 'uint16', 'int' => 'int32', 'unsigned int' => 'uint32', 'size_t' => 'uint32', 'time_t' => 'uint32', 'int64_t' => 'int64', 'long long' => 'int64', 'float' => 'float32', 'Octets' => 'octets', 'std::string' => 'octets'];
    private const VECTORS = ['CharVector' => 'int8[]', 'ByteVector' => 'uint8[]', 'ShortVector' => 'int16[]', 'WordVector' => 'uint16[]', 'IntVector' => 'int32[]', 'UintVector' => 'uint32[]', 'Int64Vector' => 'int64[]', 'OctetsVector' => 'octets[]'];
    private const RUNTIME_STRUCTURES = ['RpcRetcode' => [['retcode', 'int32', -1]], 'IntOctets' => [['m_int', 'int32', -1], ['m_octets', 'octets', 0]]];

    private array $structures = [];
    private array $sources = [];
    private array $vectors = [];
    private array $thresholds = [];
    private array $packetTypes = [];
    private array $textFields = [];

    public function __construct(private readonly string $protocolDirectory, private readonly array $rpcTypes, array $textFields)
    {
        $this->textFields = array_fill_keys($textFields, true);
    }

    public function build(): array
    {
        $this->readThresholds();
        $this->readPacketTypes();
        $this->readStructures();
        [$calls, $messages] = $this->readPackets();

        ksort($this->structures);
        ksort($calls);
        ksort($messages);

        return ['structures' => $this->structures, 'calls' => $calls, 'messages' => $messages, 'errors' => $this->readErrors()];
    }

    private function readThresholds(): void
    {
        preg_match_all('/constexpr int (\w+) = (\d+);/', $this->source('../../setting/ProtocolVersion.h'), $matches, PREG_SET_ORDER);

        foreach ($matches as [, $name, $build])
        {
            $this->thresholds[$name] = (int) $build;
        }
    }

    private function readPacketTypes(): void
    {
        preg_match_all('/((?:RPC|PROTOCOL)_\w+)\s*=\s*(\d+)/', $this->source('callid.hxx'), $matches, PREG_SET_ORDER);

        foreach ($matches as [, $name, $type])
        {
            $this->packetTypes[$name] = (int) $type;
        }
    }

    private function readErrors(): array
    {
        preg_match_all('/(ERR_\w+)\s*=\s*(\d+)/', $this->source('../share/rpc/errcode.h'), $matches, PREG_SET_ORDER);
        $errors = [];

        foreach ($matches as [, $name, $code])
        {
            $errors[(int) $code] ??= $name;
        }

        ksort($errors);

        return $errors;
    }

    private function readStructures(): void
    {
        foreach ($this->files('rpcdata') as $file)
        {
            $source = $this->source('rpcdata/' . $file);

            if (!preg_match('/class (\w+)\s*:\s*public GNET::Rpc::Data/', $source, $match))
            {
                continue;
            }

            $this->sources[$match[1]] = $source;
            preg_match_all('/typedef\s+GNET::RpcDataVector<\s*(\w+)\s*>\s+(\w+);/', $source, $vectors, PREG_SET_ORDER);

            foreach ($vectors as [, $element, $vector])
            {
                $this->vectors[$vector] = $element;
            }
        }
    }

    private function readPackets(): array
    {
        $calls = [];
        $messages = [];

        foreach ($this->files('inl') as $file)
        {
            $source = $this->source('inl/' . $file);

            if (!preg_match('/PROTOCOL_TYPE = (\w+)/', $source, $constant) || !preg_match('/new (\w+)\(\*this\)/', $source, $class) || !isset($this->packetTypes[$constant[1]]))
            {
                continue;
            }

            $name = $class[1];
            $packet = ['type' => $this->packetTypes[$constant[1]], 'max_size' => $this->maximumSize($name, $source)];

            if (str_starts_with($constant[1], 'RPC_'))
            {
                $types = $this->rpcTypes[$name] ?? throw new RuntimeException("The argument and result of $name are not listed.");
                $calls[$name] = $packet + ['argument' => $this->payloadType($types['argument']), 'result' => $this->payloadType($types['result']), 'daemon' => $types['daemon']];
                continue;
            }

            $messages[$name] = $packet + ['fields' => $this->fields($name, $source)];
        }

        return [$calls, $messages];
    }

    private function payloadType(string $type): string
    {
        return $this->type($type, $type, $type);
    }

    private function maximumSize(string $name, string $source): int
    {
        if (!preg_match('/SizePolicy\(size_t size\)\s*const\s*\{\s*return size <= (\d+);/', $source, $match))
        {
            throw new RuntimeException("$name has no size policy.");
        }

        return (int) $match[1];
    }

    private function fields(string $name, string $source): array
    {
        $declared = $this->declarations($source);
        $defaults = $this->defaults($name, $source);
        $fields = [];

        foreach ($this->wireFields($name, $this->body($name, $source, 'unmarshal')) as [$field, $since, $until])
        {
            if ($since > ServerVersion::LAST_OFFICIAL_BUILD)
            {
                continue;
            }

            $type = $this->type($name, $field, $declared[$field] ?? throw new RuntimeException("$name::$field is not declared."));
            $fields[] = [$field, $type, $since, $until > ServerVersion::LAST_OFFICIAL_BUILD ? 0 : $until, $defaults[$field] ?? 0];
        }

        return $fields;
    }

    private function type(string $name, string $field, string $declaration): string
    {
        $declaration = trim((string) preg_replace('/\s+/', ' ', $declaration));

        if ($declaration === 'Octets' && isset($this->textFields["$name.$field"]))
        {
            return 'text';
        }

        if (preg_match('/^std::(\w+)\s*<(.+)>$/', $declaration, $match))
        {
            return $this->containerType($name, $field, $match[1], $this->templateArguments($match[2]));
        }

        if (isset($this->vectors[$declaration]))
        {
            return $this->type($name, $field, $this->vectors[$declaration]) . '[]';
        }

        return self::SCALARS[$declaration] ?? self::VECTORS[$declaration] ?? $this->structureType($name, $field, $declaration);
    }

    private function containerType(string $name, string $field, string $container, array $arguments): string
    {
        $types = array_map(fn(string $argument): string => $this->type($name, $field, $argument), $arguments);

        return match ($container)
        {
            'vector', 'set' => $types[0] . '[]',
            'map' => $this->usePair(...$types) . '[]',
            'pair' => $this->usePair(...$types),
            default => throw new RuntimeException("$name::$field uses the unsupported container $container."),
        };
    }

    private function templateArguments(string $source): array
    {
        $arguments = [''];
        $depth = 0;

        foreach (str_split($source) as $character)
        {
            $depth += ['<' => 1, '>' => -1][$character] ?? 0;

            if ($character === ',' && $depth === 0)
            {
                $arguments[] = '';
                continue;
            }

            $arguments[array_key_last($arguments)] .= $character;
        }

        return array_map(trim(...), $arguments);
    }

    private function usePair(string $first, string $second): string
    {
        $name = sprintf('pair_%s_%s', str_replace('[]', '_list', $first), str_replace('[]', '_list', $second));
        $this->structures[$name] = [['first', $first, 0, 0, 0], ['second', $second, 0, 0, 0]];

        return $name;
    }

    private function structureType(string $name, string $field, string $declaration): string
    {
        if ($declaration === 'IntOctetsVector')
        {
            return $this->useStructure('IntOctets') . '[]';
        }

        if (!preg_match('/^\w+$/', $declaration))
        {
            throw new RuntimeException("$name::$field has the unsupported type $declaration.");
        }

        return $this->useStructure($declaration);
    }

    private function declarations(string $source): array
    {
        preg_match_all('/^\s*(?:mutable\s+)?((?:(?:unsigned|long)\s+)?[A-Za-z_][\w:]*(?:\s*<[^;()]*>)?)\s+(\w+)\s*(?:=[^;]*)?;/m', $source, $matches, PREG_SET_ORDER);
        $declarations = [];

        foreach ($matches as [, $type, $name])
        {
            $declarations[$name] ??= $type;
        }

        return $declarations;
    }

    private function defaults(string $name, string $source): array
    {
        preg_match_all('/[(,]\s*[\w:&\s<>]+?\bl_(\w+)\s*=\s*(-?\d+)\s*(?=[,)])/', $source, $matches, PREG_SET_ORDER);

        return array_map(intval(...), array_column($matches, 2, 1));
    }

    private function body(string $name, string $source, string $method): string
    {
        if (!preg_match('/OctetsStream\s*&\s*' . $method . '\s*\([^)]*\)\s*(?:const\s*)?\{/', $source, $match, PREG_OFFSET_CAPTURE))
        {
            throw new RuntimeException("$name has no $method method.");
        }

        $start = $match[0][1] + strlen($match[0][0]);
        $depth = 1;

        for ($position = $start; $depth > 0; $position++)
        {
            $depth += ['{' => 1, '}' => -1][$source[$position]] ?? 0;
        }

        return substr($source, $start, $position - $start - 1);
    }

    private function wireFields(string $name, string $body): array
    {
        $body = (string) preg_replace('/int protocols_version = Global::get\("protocols_version", 156\);|return os;/', '', $body);
        $body = str_replace('Global::get("protocols_version", 156)', 'protocols_version', $body);
        preg_match_all('/os\s*>>\s*(\w+)\s*;|(if)\s*\(((?:[^()]|\([^()]*\))*)\)|(else)|([{}])|(\S)/', $body, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $scopes = [[0, 0]];
        $next = [0, 0];
        $closed = [0, 0];
        $fields = [];

        foreach ($tokens as $token)
        {
            [, $field, $if, $condition, $else, $brace, $unknown] = array_pad($token, 7, null);

            if ($unknown !== null)
            {
                throw new RuntimeException("$name has an unsupported statement near '$unknown'.");
            }

            $scope = $scopes[array_key_last($scopes)];

            if ($field !== null)
            {
                $fields[] = [$field, ...$scope];
            }
            elseif ($if !== null)
            {
                $next = [max($scope[0], $this->firstBuild($name, (string) $condition)), $scope[1]];
            }
            elseif ($else !== null)
            {
                $next = [$scope[0], $closed[0]];
            }
            elseif ($brace === '{')
            {
                $scopes[] = $next;
            }
            else
            {
                $closed = array_pop($scopes);
            }
        }

        return $fields;
    }

    private function firstBuild(string $name, string $condition): int
    {
        if (str_starts_with($condition, 'ProtocolFeatures::enabled'))
        {
            return PHP_INT_MAX;
        }

        if (!preg_match('/^protocols_version (>=|>) (?:ProtocolVersion::(\w+)|(\d+))$/', $condition, $match, PREG_UNMATCHED_AS_NULL))
        {
            throw new RuntimeException("$name has the unsupported condition $condition.");
        }

        $build = $match[2] === null ? (int) $match[3] : $this->thresholds[$match[2]];

        return $match[1] === '>' ? $build + 1 : $build;
    }

    private function useStructure(string $name): string
    {
        if (isset($this->structures[$name]))
        {
            return $name;
        }

        if (isset(self::RUNTIME_STRUCTURES[$name]))
        {
            $this->structures[$name] = array_map(static fn(array $field): array => [$field[0], $field[1], 0, 0, $field[2]], self::RUNTIME_STRUCTURES[$name]);

            return $name;
        }

        $this->structures[$name] = $this->fields($name, $this->sources[$name] ?? throw new RuntimeException("The structure $name is not defined."));

        return $name;
    }

    private function files(string $directory): array
    {
        $files = scandir("$this->protocolDirectory/$directory") ?: throw new RuntimeException("Cannot list $directory.");

        return array_values(array_filter($files, static fn(string $file): bool => preg_match('/^\w+$/', $file) === 1));
    }

    private function source(string $file): string
    {
        $source = file_get_contents("$this->protocolDirectory/$file");

        if ($source === false)
        {
            throw new RuntimeException("Cannot read $file.");
        }

        return (string) preg_replace('~//[^\n]*|/\*.*?\*/~s', '', $source);
    }
}
