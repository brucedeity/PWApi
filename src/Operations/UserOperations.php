<?php

declare(strict_types=1);

namespace PWApi\Operations;

use PWApi\Marshal\Text;
use PWApi\Protocol\Daemon;

class UserOperations extends Operations
{
    public function getUser(int $userid): array
    {
        return $this->call('GetUser', ['id' => $userid])['value'];
    }

    public function getUserRoles(int $userid): array
    {
        $roles = [];

        foreach ($this->call('GetUserRoles', ['userid' => $userid])['roles'] as $role)
        {
            $roles[] = ['roleid' => $role['m_int'], 'rolename' => Text::decode((string) hex2bin($role['m_octets']))];
        }

        return $roles;
    }

    public function forbidUser(int $operation, int $userid, int $time, string $reason, int $gmuserid = 0, int $source = 0): array
    {
        return $this->call('ForbidUser', ['operation' => $operation, 'gmuserid' => $gmuserid, 'source' => $source, 'userid' => $userid, 'time' => $time, 'reason' => $reason])['forbid'];
    }

    public function dbGetConsumeInfos(array $playerlist): array
    {
        return $this->call('DBGetConsumeInfos', ['playerlist' => $playerlist])['playerlist'];
    }

    public function iwebAutolockSet(int $userid, int $locktime): void
    {
        $this->request('IWebAutolockSet', ['tid' => random_int(1, 0x7fffffff), 'userid' => $userid, 'locktime' => $locktime], Daemon::GDELIVERYD, ['tid']);
    }
}
