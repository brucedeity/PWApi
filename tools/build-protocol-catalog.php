<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PWApi\Tools\CatalogWriter;
use PWApi\Tools\ProtocolCatalogBuilder;

if ($argc !== 3)
{
    fwrite(STDERR, "Usage: php tools/build-protocol-catalog.php <vex cnet directory> <output file>\n");
    exit(1);
}

$rpcTypes = json_decode((string) file_get_contents(__DIR__ . '/rpc-types.json'), true, 4, JSON_THROW_ON_ERROR);
$textFields = json_decode((string) file_get_contents(__DIR__ . '/text-fields.json'), true, 4, JSON_THROW_ON_ERROR);
$catalog = (new ProtocolCatalogBuilder($argv[1], $rpcTypes, $textFields))->build();

CatalogWriter::write($argv[2], $catalog);
printf("%d structures, %d calls, %d messages\n", count($catalog['structures']), count($catalog['calls']), count($catalog['messages']));
