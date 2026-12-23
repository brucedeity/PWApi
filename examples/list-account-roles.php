<?php

declare(strict_types=1);

$api = require __DIR__ . '/bootstrap.php';

$userid = (int) ($argv[1] ?? exit("Usage: php list-account-roles.php <userid>\n"));

foreach ($api->user->getUserRoles($userid) as $role)
{
    printf("%d %s\n", $role['roleid'], $role['rolename']);
}
