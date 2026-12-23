<?php

declare(strict_types=1);

use PWApi\Operations\GameMasterOperations;

$api = require __DIR__ . '/bootstrap.php';

if ($argc !== 5)
{
    exit("Usage: php punish.php <kick|mute|trade> <roleid> <seconds> <reason>\n");
}

[, $action, $roleid, $seconds, $reason] = $argv;

match ($action)
{
    'kick' => $api->gameMaster->gmKickoutRole((int) $roleid, (int) $seconds, $reason),
    'mute' => $api->gameMaster->gmForbidRole(GameMasterOperations::FBD_FORBID_TALK, (int) $roleid, (int) $seconds, $reason),
    'trade' => $api->gameMaster->gmForbidRole(GameMasterOperations::FBD_FORBID_TRADE, (int) $roleid, (int) $seconds, $reason),
};

foreach ($api->role->getRoleForbid((int) $roleid) as $forbid)
{
    printf("type %d for %d s: %s\n", $forbid['type'], $forbid['time'], $forbid['reason']);
}
