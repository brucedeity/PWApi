<?php

declare(strict_types=1);

namespace PWApi\Tests;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PWApi\Exceptions\ProtocolException;
use PWApi\Protocol\Call;
use PWApi\Protocol\Field;
use PWApi\Protocol\Message;
use PWApi\Protocol\Protocol;
use PWApi\Protocol\ProtocolBuilder;
use PWApi\Protocol\ServerExtension;
use PWApi\Protocol\ServerVersion;

final class ProtocolBuilderTest extends TestCase
{
    public function testACustomBuildNeedsAnExtension(): void
    {
        $this->expectException(ProtocolException::class);
        $this->expectExceptionMessage('protocols_version 172 is not official');
        new Protocol(new ServerVersion(172));
    }

    #[DataProvider('conflicts')]
    public function testConflictsAreRefused(Closure $register, string $message): void
    {
        $this->expectException(ProtocolException::class);
        $this->expectExceptionMessage($message);
        new Protocol(new ServerVersion(152), self::extension($register));
    }

    public static function conflicts(): array
    {
        return
        [
            'repeated packet type' => [static fn(ProtocolBuilder $protocol) => $protocol->addMessage(new Message('Mine', 8003, 64)), 'already belongs to GetRoleData'],
            'repeated packet name' => [static fn(ProtocolBuilder $protocol) => $protocol->addCall(new Call('GetRole', 20001, 64, 'RoleId', 'RoleRes', 'gamedbd')), 'GetRole is already defined'],
            'repeated structure' => [static fn(ProtocolBuilder $protocol) => $protocol->addStructure('GRoleBase'), 'GRoleBase is already defined'],
            'repeated field' => [static fn(ProtocolBuilder $protocol) => $protocol->addField('GRoleBase', new Field('name', 'text')), 'repeated field name'],
            'unknown type' => [static fn(ProtocolBuilder $protocol) => $protocol->addField('GRoleBase', new Field('extra', 'GNothing')), 'GNothing does not exist'],
            'unknown result' => [static fn(ProtocolBuilder $protocol) => $protocol->addCall(new Call('Mine', 20001, 64, 'RoleId', 'GNothing', 'gamedbd')), 'GNothing does not exist'],
            'unknown anchor' => [static fn(ProtocolBuilder $protocol) => $protocol->addField('GRoleBase', new Field('extra', 'int32'), after: 'nothing'), 'GRoleBase has no field nothing'],
            'field from another build' => [static fn(ProtocolBuilder $protocol) => $protocol->removeField('GRewardStore', 'cash_vip_info'), 'no field cash_vip_info in protocols_version 152'],
            'structure inside itself' => [static fn(ProtocolBuilder $protocol) => $protocol->addStructure('GLoop', new Field('again', 'GLoop')), 'GLoop contains itself'],
            'repeated error' => [static fn(ProtocolBuilder $protocol) => $protocol->addError(60, 'ERR_MINE'), 'Error 60 is already ERR_DATANOTFIND'],
        ];
    }

    public function testExtensionsAreAppliedInOrderAndLeaveTheOfficialProtocolUntouched(): void
    {
        $first = self::extension(static fn(ProtocolBuilder $protocol) => $protocol->addField('RoleId', new Field('zone', 'int32')));
        $second = self::extension(static fn(ProtocolBuilder $protocol) => $protocol->addField('RoleId', new Field('line', 'uint8'), after: 'zone')->setMaxSize('GetRole', 1048576));
        $custom = new Protocol(new ServerVersion(152), $first, $second);
        $official = new Protocol(new ServerVersion(152));

        self::assertSame(['id', 'zone', 'line'], array_column($custom->fields('RoleId'), 'name'));
        self::assertSame(1048576, $custom->call('GetRole')->maxSize);
        self::assertSame(['id'], array_column($official->fields('RoleId'), 'name'));
        self::assertSame(524288, $official->call('GetRole')->maxSize);
    }

    private static function extension(Closure $register): ServerExtension
    {
        return new class($register) implements ServerExtension
        {
            public function __construct(private readonly Closure $register)
            {
            }

            public function register(ProtocolBuilder $protocol): void
            {
                ($this->register)($protocol);
            }

            public function operations(): array
            {
                return [];
            }
        };
    }
}
