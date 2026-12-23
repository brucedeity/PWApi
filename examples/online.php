<?php

declare(strict_types=1);

$api = require __DIR__ . '/bootstrap.php';

printf("%d connected\n", $api->gameMaster->gmOnlineNum()['total_num']);

foreach ($api->gameMaster->gmListOnlineUser() as $user)
{
    printf("account %d, role %d %s\n", $user['userid'], $user['roleid'], $user['name']);
}
