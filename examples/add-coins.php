<?php

declare(strict_types=1);

use PWApi\Operations\GameMasterOperations;

$api = require __DIR__ . '/bootstrap.php';

const MAX_MONEY = 200000000;

if ($argc !== 3)
{
    exit("Usage: php add-coins.php <roleid> <coins>\n");
}

[, $roleid, $coins] = array_map(intval(...), $argv);

if ($api->gameMaster->gmQueryRoleInfo($roleid) !== GameMasterOperations::STATUS_OFFLINE)
{
    exit("The role is online. Ask the player to leave the game first.\n");
}

$role = $api->role->getRoleData($roleid);
$money = $role['pocket']['money'] + $coins;

if ($money < 0 || $money > MAX_MONEY)
{
    exit("The inventory would have $money coins, outside the limit.\n");
}

$role['pocket']['money'] = $money;
$api->role->putRoleData($role);

echo "{$role['base']['name']} now has $money coins.\n";
