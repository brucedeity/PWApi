<?php

declare(strict_types=1);

$api = require __DIR__ . '/bootstrap.php';

$name = $argv[1] ?? exit("Usage: php any-call.php <Call> [json]\n");
$argument = $api->client->marshaller->defaults($api->client->protocol->call($name)->argument);
$changes = json_decode($argv[2] ?? '{}', true, flags: JSON_THROW_ON_ERROR);

echo json_encode($api->client->call($name, array_replace($argument, $changes)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
