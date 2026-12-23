<?php

declare(strict_types=1);

namespace PWApi\Tools;

use RuntimeException;

final class CatalogWriter
{
    public static function write(string $file, array $catalog): void
    {
        $lines = ['<?php', '', 'declare(strict_types=1);', '', 'return', '['];

        foreach ($catalog as $section => $entries)
        {
            $lines[] = '    ' . self::export($section) . ' =>';
            $lines[] = '    [';

            foreach ($entries as $name => $entry)
            {
                $lines[] = '        ' . self::export($name) . ' => ' . self::export($entry) . ',';
            }

            $lines[] = '    ],';
        }

        $lines[] = '];';

        if (file_put_contents($file, implode("\n", $lines) . "\n") === false)
        {
            throw new RuntimeException("Cannot write $file.");
        }
    }

    private static function export(mixed $value): string
    {
        if (!is_array($value))
        {
            return var_export($value, true);
        }

        $items = [];

        foreach ($value as $key => $item)
        {
            $items[] = array_is_list($value) ? self::export($item) : self::export($key) . ' => ' . self::export($item);
        }

        return '[' . implode(', ', $items) . ']';
    }
}
