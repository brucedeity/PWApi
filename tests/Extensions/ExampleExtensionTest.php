<?php

declare(strict_types=1);

namespace PWApi\Tests\Extensions;

use PWApi\Extensions\Example\ExampleExtension;
use PWApi\Extensions\Example\RankingOperations;
use PWApi\Marshal\Marshaller;
use PWApi\Protocol\ServerExtension;
use PWApi\PWApi;
use PWApi\Testing\ExtensionTestCase;

final class ExampleExtensionTest extends ExtensionTestCase
{
    protected function extension(): ServerExtension
    {
        return new ExampleExtension();
    }

    protected function builds(): array
    {
        return [152, 156, 159, 160, 172];
    }

    public function testTheWardrobeAppearsOnlyFromItsBuild(): void
    {
        self::assertArrayHasKey('reserved2', (new Marshaller($this->protocol(159)))->defaults('GRoleBase'));
        self::assertArrayHasKey('wardrobe', (new Marshaller($this->protocol(160)))->defaults('GRoleBase'));
    }

    public function testBuybackIsWrittenAfterReserved2(): void
    {
        $marshaller = new Marshaller($this->protocol(172));
        $pocket = [...$marshaller->defaults('GRolePocket'), 'reserved2' => 5];

        self::assertSame('0000000500', bin2hex(substr($marshaller->marshal('GRolePocket', $pocket), -5)));
    }

    public function testTheOperationsAreAvailable(): void
    {
        $api = PWApi::fromArray(['protocols_version' => 172, 'extensions' => [ExampleExtension::class], 'endpoints' => ['gamedbd' => '127.0.0.1:29400']]);

        self::assertInstanceOf(RankingOperations::class, $api->operations('ranking'));
        self::assertSame('ERR_RANKING_CLOSED', $api->client->protocol->error(901));
    }
}
