<?php

declare(strict_types=1);

namespace PWApi\Extensions\Example;

use PWApi\Protocol\Call;
use PWApi\Protocol\Daemon;
use PWApi\Protocol\Field;
use PWApi\Protocol\ProtocolBuilder;
use PWApi\Protocol\ServerExtension;

final class ExampleExtension implements ServerExtension
{
    private const FIRST_BUILD_WITH_WARDROBE = 160;
    private const RPC_GETROLERANKING = 20001;
    private const ERR_RANKING_CLOSED = 901;

    public function register(ProtocolBuilder $protocol): void
    {
        if ($protocol->version->build >= self::FIRST_BUILD_WITH_WARDROBE)
        {
            $protocol->replaceField('GRoleBase', 'reserved2', new Field('wardrobe', 'octets'));
        }

        $protocol->addField('GRolePocket', new Field('buyback', 'GRoleInventory[]'), after: 'reserved2');
        $protocol->addStructure('GRankingEntry', new Field('roleid', 'uint32'), new Field('rolename', 'text'), new Field('points', 'int64'));
        $protocol->addStructure('GetRoleRankingArg', new Field('season', 'int32', default: 1));
        $protocol->addStructure('GetRoleRankingRes', new Field('retcode', 'int32', default: -1), new Field('entries', 'GRankingEntry[]'));
        $protocol->addCall(new Call('GetRoleRanking', self::RPC_GETROLERANKING, 65536, 'GetRoleRankingArg', 'GetRoleRankingRes', Daemon::GAMEDBD));
        $protocol->addError(self::ERR_RANKING_CLOSED, 'ERR_RANKING_CLOSED');
    }

    public function operations(): array
    {
        return ['ranking' => RankingOperations::class];
    }
}
