<?php

declare(strict_types=1);

$api = require __DIR__ . '/bootstrap.php';

$api->chat->chatBroadCast($argv[1] ?? exit("Usage: php broadcast.php <message>\n"));

echo "Sent.\n";
