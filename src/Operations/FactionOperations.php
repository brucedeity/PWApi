<?php

declare(strict_types=1);

namespace PWApi\Operations;

class FactionOperations extends Operations
{
    public function getFactionInfo(int $fid): array
    {
        return $this->call('GetFactionInfo', ['fid' => $fid])['value'];
    }

    public function getFactionDetail(int $fid): array
    {
        return $this->call('GetFactionDetail', ['fid' => $fid])['value'];
    }

    public function getUserFaction(int $roleid): array
    {
        return $this->call('GetUserFaction', ['rid' => $roleid]);
    }

    public function dbBattleLoad(): array
    {
        return $this->call('DBBattleLoad', [])['cities'];
    }
}
