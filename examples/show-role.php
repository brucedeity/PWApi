<?php

declare(strict_types=1);

$api = require __DIR__ . '/bootstrap.php';

$roleid = (int) ($argv[1] ?? exit("Usage: php show-role.php <roleid>\n"));
$role = $api->role->getRoleData($roleid);

printf("%s (%d), account %d\n", $role['base']['name'], $role['base']['id'], $role['base']['userid']);
printf("Level %d, %d coins, %d items in the inventory\n", $role['status']['level'], $role['pocket']['money'], count($role['pocket']['items']));
printf("Position %.1f %.1f %.1f in map %d\n", $role['status']['posx'], $role['status']['posy'], $role['status']['posz'], $role['status']['worldtag']);

foreach ($role['equipment']['inv'] as $item)
{
    printf("Slot %d: item %d\n", $item['pos'], $item['id']);
}
