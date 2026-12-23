<?php

declare(strict_types=1);

namespace PWApi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PWApi\Http\Gateway;

final class GatewayTest extends TestCase
{
    private const FULL_TOKEN = 'full-0123456789012345678901234567890';
    private const READ_TOKEN = 'read-0123456789012345678901234567890';

    private static FakeDaemon $daemon;

    public static function setUpBeforeClass(): void
    {
        self::$daemon = new FakeDaemon('answer');
    }

    public static function tearDownAfterClass(): void
    {
        self::$daemon->stop();
    }

    #[DataProvider('requests')]
    public function testEachRequestHasItsStatus(int $status, string $method, string $path, string $token, string $body, string $expected): void
    {
        $gateway = new Gateway(self::$daemon->api(), [self::FULL_TOKEN => ['*'], self::READ_TOKEN => ['role/getRoleBase', 'user/*']]);
        $response = $gateway->handle($method, $path, "Bearer $token", $body);

        self::assertStringContainsString($expected, $response->body);
        self::assertSame($status, $response->status);
    }

    public static function requests(): array
    {
        return
        [
            'operation' => [200, 'POST', '/role/getRoleBase', self::READ_TOKEN, '{"roleid":7}', '"name":"Role7"'],
            'any call' => [200, 'POST', '/rpc/GetRoleBase', self::FULL_TOKEN, '{"id":8}', '"name":"Role8"'],
            'group permission' => [200, 'POST', '/user/getUserRoles', self::READ_TOKEN, '{"userid":1}', '"rolename":"Ação"'],
            'no token' => [401, 'POST', '/role/getRoleBase', '', '{}', 'token'],
            'no permission' => [403, 'POST', '/rpc/DelUser', self::READ_TOKEN, '{}', 'cannot use'],
            'wrong method' => [405, 'GET', '/role/getRoleBase', self::FULL_TOKEN, '', 'POST'],
            'wrong path' => [404, 'POST', '/role', self::FULL_TOKEN, '', '/group/operation'],
            'constructor' => [404, 'POST', '/role/__construct', self::FULL_TOKEN, '{}', 'does not exist'],
            'inner method' => [404, 'POST', '/role/fields', self::FULL_TOKEN, '{}', 'does not exist'],
            'unknown group' => [400, 'POST', '/nothing/get', self::FULL_TOKEN, '{}', 'no operations'],
            'unknown call' => [400, 'POST', '/rpc/Nothing', self::FULL_TOKEN, '{}', 'does not exist'],
            'missing argument' => [400, 'POST', '/role/getRoleBase', self::FULL_TOKEN, '{}', 'needs roleid'],
            'unknown argument' => [400, 'POST', '/role/getRoleBase', self::FULL_TOKEN, '{"roleid":1,"x":1}', 'does not accept x'],
            'wrong type' => [400, 'POST', '/role/getRoleBase', self::FULL_TOKEN, '{"roleid":"abc"}', 'must be of type int'],
            'invalid json' => [400, 'POST', '/role/getRoleBase', self::FULL_TOKEN, '{', 'Invalid JSON'],
            'server error' => [422, 'POST', '/role/getRoleBase', self::FULL_TOKEN, '{"roleid":404}', '"retcode":60'],
            'timeout' => [504, 'POST', '/gameMaster/gmOnlineNum', self::FULL_TOKEN, '', 'did not answer'],
        ];
    }
}
