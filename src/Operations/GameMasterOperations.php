<?php

declare(strict_types=1);

namespace PWApi\Operations;

use PWApi\Exceptions\NoResponseException;
use PWApi\Protocol\Daemon;

class GameMasterOperations extends Operations
{
    public const STATUS_OFFLINE = 0;
    public const STATUS_ONGAME = 5;
    public const FBD_FORBID_LOGIN = 100;
    public const FBD_FORBID_TALK = 101;
    public const FBD_FORBID_TRADE = 102;
    public const FBD_FORBID_SELL = 103;
    private const HANDLE_BEGIN = -1;
    private const HANDLE_END = -1;

    public function gmOnlineNum(): array
    {
        return $this->request('GMOnlineNum', ['localsid' => self::localsid()], Daemon::GDELIVERYD, ['localsid']);
    }

    public function gmListOnlineUser(): array
    {
        $users = [];
        $visited = [];
        $handler = self::HANDLE_BEGIN;

        do
        {
            $visited[$handler] = true;
            $page = $this->request('GMListOnlineUser', ['localsid' => self::localsid(), 'handler' => $handler], Daemon::GDELIVERYD, ['localsid']);
            array_push($users, ...$page['userlist']);
            $handler = $page['handler'];

            if ($handler !== self::HANDLE_END && isset($visited[$handler]))
            {
                throw new NoResponseException("GMListOnlineUser returned the page $handler twice.");
            }
        }
        while ($handler !== self::HANDLE_END);

        return $users;
    }

    public function gmQueryRoleInfo(int $roleid): int
    {
        return $this->call('GMQueryRoleInfo', ['id' => $roleid])['status'];
    }

    public function gmKickoutRole(int $kickroleid, int $forbid_time, string $reason): void
    {
        $this->request('GMKickoutRole', ['kickroleid' => $kickroleid, 'forbid_time' => $forbid_time, 'reason' => $reason, 'localsid' => self::localsid()], Daemon::GDELIVERYD, ['localsid', 'kickroleid']);
    }

    public function gmForbidRole(int $fbd_type, int $dstroleid, int $forbid_time, string $reason): void
    {
        $this->send('GMForbidRole', ['fbd_type' => $fbd_type, 'localsid' => self::localsid(), 'dstroleid' => $dstroleid, 'forbid_time' => $forbid_time, 'reason' => $reason], Daemon::GDELIVERYD);
    }

    public function gmGetGameAttri(int $attribute): string
    {
        return $this->call('GMGetGameAttri', ['attribute' => $attribute])['value'];
    }

    public function gmSetGameAttri(int $attribute, string $value): void
    {
        $this->call('GMSetGameAttri', ['attribute' => $attribute, 'value' => $value]);
    }

    private static function localsid(): int
    {
        return random_int(1, 0x7fffffff);
    }
}
