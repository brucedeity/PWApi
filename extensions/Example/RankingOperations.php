<?php

declare(strict_types=1);

namespace PWApi\Extensions\Example;

use PWApi\Operations\Operations;

final class RankingOperations extends Operations
{
    public function getRoleRanking(int $season): array
    {
        return $this->call('GetRoleRanking', ['season' => $season])['entries'];
    }
}
