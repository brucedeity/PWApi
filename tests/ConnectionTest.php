<?php

declare(strict_types=1);

namespace PWApi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PWApi\Exceptions\ConnectionException;
use PWApi\Exceptions\NoResponseException;
use PWApi\Exceptions\ServerErrorException;

final class ConnectionTest extends TestCase
{
    #[DataProvider('healthyBehaviours')]
    public function testAnswersArriveWhateverTheFraming(string $behaviour): void
    {
        $daemon = new FakeDaemon($behaviour);
        $api = $daemon->api();

        self::assertSame('Role1024', $api->role->getRoleBase(1024)['name']);
        self::assertSame(77, $api->role->getRoleBase(77)['id']);
    }

    public static function healthyBehaviours(): array
    {
        return [['answer'], ['greeting'], ['bytes']];
    }

    public function testPipelinedAnswersAreMatchedByXidInAnyOrder(): void
    {
        $daemon = new FakeDaemon('reversed');
        $results = $daemon->api(['pipeline' => 8])->client->callMany('GetRoleBase', array_map(static fn(int $id): array => ['id' => $id], range(1, 64)));

        self::assertSame(range(1, 64), array_column(array_column($results, 'value'), 'id'));
    }

    public function testManyRequestsAreAnsweredThroughTheWindow(): void
    {
        $daemon = new FakeDaemon('answer');
        $results = $daemon->api()->client->callMany('GetRoleBase', array_map(static fn(int $id): array => ['id' => $id], range(1, 2000)));

        self::assertSame(range(1, 2000), array_column(array_column($results, 'value'), 'id'));
    }

    #[DataProvider('endlessBehaviours')]
    public function testNoServerCanMakeTheCallWaitForever(string $behaviour): void
    {
        $daemon = new FakeDaemon($behaviour);
        $started = hrtime(true);

        try
        {
            $daemon->api()->role->getRoleBase(1);
            self::fail('The call should not have finished.');
        }
        catch (NoResponseException $exception)
        {
            self::assertStringContainsString('did not answer within 400 ms', $exception->getMessage());
            self::assertLessThan(800, (hrtime(true) - $started) / 1e6);
        }
    }

    public static function endlessBehaviours(): array
    {
        return [['silent'], ['chatter']];
    }

    public function testAClosedConnectionFailsAtOnce(): void
    {
        $daemon = new FakeDaemon('half');
        $started = hrtime(true);

        try
        {
            $daemon->api()->role->getRoleBase(1);
            self::fail('The call should not have finished.');
        }
        catch (NoResponseException $exception)
        {
            self::assertStringContainsString('closed the connection', $exception->getMessage());
            self::assertLessThan(200, (hrtime(true) - $started) / 1e6);
        }
    }

    public function testAnAbsurdSizeIsRefusedWithoutReadingIt(): void
    {
        $daemon = new FakeDaemon('huge');
        $this->expectException(NoResponseException::class);
        $this->expectExceptionMessage('above the limit');
        $daemon->api()->role->getRoleBase(1);
    }

    public function testAConnectionClosedByTheServerIsReopenedBeforeTheNextCall(): void
    {
        $daemon = new FakeDaemon('stale');
        $api = $daemon->api();

        foreach (range(1, 4) as $id)
        {
            self::assertSame($id, $api->role->getRoleBase($id)['id']);
            usleep(60000);
        }
    }

    public function testTheConnectionStillWorksAfterATimeout(): void
    {
        $daemon = new FakeDaemon('answer');
        $api = $daemon->api();

        try
        {
            $api->client->request('GMOnlineNum', ['gmroleid' => 0, 'localsid' => 1], 'GMOnlineNum_Re', 'gdeliveryd');
            self::fail('The daemon does not answer this message.');
        }
        catch (NoResponseException)
        {
            self::assertSame(5, $api->role->getRoleBase(5)['id']);
        }
    }

    public function testARefusedConnectionSaysNothingWasSentAndOpensTheBreaker(): void
    {
        $daemon = new FakeDaemon('answer');
        $api = $daemon->api(['breakerFailures' => 3, 'breakerSeconds' => 1]);
        $daemon->stop();
        $messages = [];

        for ($attempt = 0; $attempt < 4; $attempt++)
        {
            try
            {
                $api->role->getRoleBase(1);
            }
            catch (ConnectionException $exception)
            {
                $messages[] = $exception->getMessage();
            }
        }

        self::assertStringContainsString('Cannot connect', $messages[2]);
        self::assertStringContainsString('allowed after 1 s', $messages[3]);
        sleep(2);
        $this->expectExceptionMessage('Cannot connect');
        $api->role->getRoleBase(1);
    }

    public function testAFrozenServerStopsHoldingEveryCall(): void
    {
        $daemon = new FakeDaemon('silent');
        $api = $daemon->api(['responseMs' => 50, 'breakerFailures' => 3, 'breakerSeconds' => 30]);
        $exceptions = [];

        for ($attempt = 0; $attempt < 5; $attempt++)
        {
            try
            {
                $api->role->getRoleBase(1);
            }
            catch (ConnectionException | NoResponseException $exception)
            {
                $exceptions[] = $exception::class;
            }
        }

        self::assertSame([NoResponseException::class, NoResponseException::class, NoResponseException::class, ConnectionException::class, ConnectionException::class], $exceptions);
    }

    public function testServerErrorsCarryTheOfficialName(): void
    {
        $daemon = new FakeDaemon('answer');

        try
        {
            $daemon->api()->role->getRoleBase(404);
            self::fail('The server returned an error.');
        }
        catch (ServerErrorException $exception)
        {
            self::assertSame(60, $exception->retcode);
            self::assertSame('ERR_DATANOTFIND', $exception->error);
        }
    }

    public function testRepliesOfOtherRequestsAreIgnored(): void
    {
        $daemon = new FakeDaemon('answer');
        $this->expectExceptionMessage('ERR_MS_BOXFULL');
        $daemon->api()->mail->sysSendMail(404, 'Título', 'Texto');
    }

    public function testOnlineUsersAreReadPageByPage(): void
    {
        $daemon = new FakeDaemon('answer');

        self::assertSame([0, 1, 2, 3], array_column($daemon->api()->gameMaster->gmListOnlineUser(), 'userid'));
    }

    public function testUserRolesHaveReadableNames(): void
    {
        $daemon = new FakeDaemon('answer');

        self::assertSame([['roleid' => 1024, 'rolename' => 'Ação']], $daemon->api()->user->getUserRoles(16));
    }
}
