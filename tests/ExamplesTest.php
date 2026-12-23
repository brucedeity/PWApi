<?php

declare(strict_types=1);

namespace PWApi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExamplesTest extends TestCase
{
    private const TOKEN = 'example-01234567890123456789012345678901';
    private const START_ATTEMPTS = 100;

    private static FakeDaemon $daemon;
    private static string $config;

    public static function setUpBeforeClass(): void
    {
        self::$daemon = new FakeDaemon('server');
        self::$config = self::writeConfig(self::$daemon->address);
    }

    public static function tearDownAfterClass(): void
    {
        self::$daemon->stop();
        unlink(self::$config);
    }

    #[DataProvider('examples')]
    public function testEveryExampleRuns(string $script, array $arguments, string $expected): void
    {
        self::assertSame($expected, self::runExample($script, $arguments, self::$config));
    }

    public static function examples(): array
    {
        return
        [
            ['show-role', ['1024'], "Role1024 (1024), account 0\nLevel 24, 500 coins, 0 items in the inventory\nPosition 0.0 0.0 0.0 in map 0\n"],
            ['list-account-roles', ['32'], "1024 Ação\n"],
            ['online', [], "4 connected\naccount 0, role -1 \naccount 1, role -1 \naccount 2, role -1 \naccount 3, role -1 \n"],
            ['send-mail', ['1024', '11208', '1'], "Sent.\n"],
            ['send-mail', ['404', '11208', '1'], "Refused by the server: ERR_MS_BOXFULL.\n"],
            ['add-coins', ['1024', '5000'], "Role1024 now has 5500 coins.\n"],
            ['add-coins', ['1024', '200000000'], "The inventory would have 200000500 coins, outside the limit.\n"],
            ['ranking', ['1024', '1056', '1040'], "56 Role1056\n40 Role1040\n24 Role1024\n"],
            ['broadcast', ['Event in 5 minutes'], "Sent.\n"],
            ['punish', ['kick', '1', '60', 'Spam'], "type 100 for 60 s: Spam\n"],
            ['any-call', ['GetFactionInfo', '{"fid":1}'], json_encode(['retcode' => 0, 'value' => ['fid' => 0, 'name' => '', 'level' => 0, 'master' => ['rid' => 0, 'role' => 0], 'member' => [], 'announce' => '', 'sysinfo' => '']], JSON_PRETTY_PRINT) . "\n"],
        ];
    }

    public function testEveryExampleIsCovered(): void
    {
        $scripts = array_map(static fn(string $file): string => basename($file, '.php'), glob(__DIR__ . '/../examples/*.php') ?: []);

        self::assertSame([], array_values(array_diff($scripts, array_column(self::examples(), 0), ['bootstrap', 'http-client'])));
    }

    public function testAPunishmentDoesNotWaitForAnAnswerTheServerNeverSends(): void
    {
        $daemon = new FakeDaemon('server');
        $started = hrtime(true);
        $api = $daemon->api();
        $api->gameMaster->gmForbidRole($api->gameMaster::FBD_FORBID_TALK, 2, 3600, 'Spam');

        self::assertLessThan(100, (hrtime(true) - $started) / 1e6);
        self::assertSame([['type' => 101, 'time' => 3600, 'createtime' => 0, 'reason' => 'Spam']], $api->role->getRoleForbid(2));
    }

    public function testTheHttpClientReadsAnswersAndErrors(): void
    {
        $daemon = new FakeDaemon('server');
        $config = self::writeConfig($daemon->address);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $server = proc_open([PHP_BINARY, '-S', $address, __DIR__ . '/Fixtures/gateway.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PWAPI_CONFIG' => $config]);

        try
        {
            for ($attempt = 0; $attempt < self::START_ATTEMPTS && @stream_socket_client("tcp://$address") === false; $attempt++)
            {
                usleep(20000);
            }

            self::assertSame("Role7\n", self::runExample('http-client', ["http://$address", self::TOKEN, '7'], $config));
            self::assertStringContainsString('ERR_DATANOTFIND', self::runExample('http-client', ["http://$address", self::TOKEN, '404'], $config));
        }
        finally
        {
            proc_terminate($server);
            proc_close($server);
            unlink($config);
        }
    }

    private static function writeConfig(string $address): string
    {
        $config = (string) tempnam(sys_get_temp_dir(), 'pwapi-config');
        $settings = ['server' => ['endpoints' => ['gamedbd' => $address, 'gdeliveryd' => $address, 'gprovider' => $address]], 'tokens' => [self::TOKEN => ['*']]];
        file_put_contents($config, '<?php return ' . var_export($settings, true) . ';');

        return $config;
    }

    private static function runExample(string $script, array $arguments, string $config): string
    {
        $process = proc_open([PHP_BINARY, __DIR__ . "/../examples/$script.php", ...$arguments], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, ['PWAPI_CONFIG' => $config]);
        $output = (string) stream_get_contents($pipes[1]);
        self::assertSame(0, proc_close($process), $output);

        return $output;
    }
}
