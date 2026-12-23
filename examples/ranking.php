<?php

declare(strict_types=1);

$api = require __DIR__ . '/bootstrap.php';

$roleids = array_map(intval(...), array_slice($argv, 1)) ?: exit("Usage: php ranking.php <roleid>...\n");
$ranking = [];

foreach ($api->role->getRoleDataMany($roleids) as $result)
{
    if ($result['retcode'] === 0)
    {
        $ranking[$result['value']['base']['name']] = $result['value']['status']['level'];
    }
}

arsort($ranking);

foreach ($ranking as $name => $level)
{
    echo "$level $name\n";
}
