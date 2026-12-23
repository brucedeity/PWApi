# PWApi

PHP client for the Perfect World server daemons (`gamedbd`, `gdeliveryd` and the others), speaking their own protocol (GNET) with the same names used in the server and client code.

- **Broad**: 239 RPCs, 691 messages and 576 structures, from `protocols_version` 7 (client 1.2.2) to 156 (client 1.5.5), the last official one.
- **Made to be adapted**: a custom server is described by an [extension](docs/EXTENSIONS.md). Nobody has to edit the official protocol.
- **Never waits forever**: every connection, request and answer has a deadline.
- **Fast**: persistent connections and pipelining. No dependencies.

Requires 64-bit PHP 8.2 or newer.

## Install

```bash
composer require brucedeity/pwapi
```

## Use

```php
use PWApi\Protocol\Daemon;
use PWApi\PWApi;

$api = PWApi::fromArray([
    'protocols_version' => 156,
    'endpoints' => [
        Daemon::GAMEDBD => '127.0.0.1:29400',
        Daemon::GDELIVERYD => '127.0.0.1:29100',
        Daemon::GPROVIDER => '127.0.0.1:29300',
    ],
]);

$role = $api->role->getRoleData(1024);
$role['status']['level'] = 105;
$api->role->putRoleData($role);

$api->mail->sysSendMail(1024, 'Reward', 'Thank you for playing', ['id' => 11208, 'count' => 1, 'max_count' => 1]);
$api->chat->chatBroadCast('The event starts in 5 minutes');
$online = $api->gameMaster->gmListOnlineUser();
```

Any call or message of the protocol can be used, even without a ready operation:

```php
$api->client->call('GetRoleBase', ['id' => 1024]);
$api->client->callMany('GetRoleBase', [['id' => 1024], ['id' => 1040]]);
$api->client->request('GMOnlineNum', ['gmroleid' => 0, 'localsid' => 1], 'GMOnlineNum_Re', Daemon::GDELIVERYD);
```

More in [`examples`](examples): roles, mail, ranking, punishments and a website using the HTTP API.

`callMany` sends everything through one connection and returns the results in the same order. Each result keeps its own `retcode`, which the caller checks.

**Edit a role only while it is offline.** The game server keeps online roles in memory and writes them over your change. `$api->gameMaster->gmQueryRoleInfo($roleid)` returns its status.

## Values

| Wire type | PHP |
|---|---|
| `int8` to `uint32`, `int64` | `int`, refused when out of range |
| `float32`, `float64` | `float` |
| `text` (names, messages) | UTF-8 `string`; bytes that are not valid text come as `['octets' => hexadecimal]` and are written back unchanged |
| `octets` | hexadecimal `string` |
| `Type[]` | list |

A structure needs all of its fields: a missing or unknown field is refused, never filled in silently. `$api->client->marshaller->defaults('GRoleInventory')` returns a structure with the defaults of the server code.

## Choosing `protocols_version`

It is the version of the protocol spoken by the **server**, named after the build of `elements.data`. A server that kept the 1.5.5 daemons and only received a newer client still uses 156.

| First build | Client | First build | Client |
|---|---|---|---|
| 7 | 1.2.2 | 70 | 1.4.6 |
| 10 | 1.3.1 | 84 | 1.4.7 |
| 12 | 1.3.6 | 85 | 1.4.8 |
| 13 | 1.3.7 | 87 | 1.4.9 |
| 14 | 1.3.9 | 88 | 1.5.0 |
| 22 | 1.4.0 | 100 | 1.5.1 |
| 27 | 1.4.1 | 124 | 1.5.2 |
| 29 | 1.4.2 | 133 | 1.5.3 |
| 53 | 1.4.4 | 154 | 1.5.4 |
| 62 | 1.4.5 | 155 | 1.5.5 |

Above 156 there is no official server, so the version is accepted only together with an extension.

### Not in the catalog yet

Some packets exchanged between the 1.5.5 client and its server have no confirmed layout here: homestead (`Home...`), red envelopes (`RedEnvelope...`), enemy list, login queue, solo challenge ranking, some of the cross-server battle (`MN...`) and `GMShutupRole`. An [extension](docs/EXTENSIONS.md) can add them.

## Errors

| Exception | Meaning | Try again? |
|---|---|---|
| `ConnectionException` | nothing was sent | yes |
| `NoResponseException` | the request may have been executed | only for reads |
| `ServerErrorException` | the server refused; has `retcode` and `error` (`ERR_...`) | depends on the error |
| `MarshalException` | a value is invalid, or the answer does not match the version | no |
| `ProtocolException` | the packet does not exist, or an extension conflicts | no |

All of them extend `PWApiException`. The library never repeats a request by itself.

## Limits

| Setting | Default | |
|---|---|---|
| `connectMs` | 500 | time to connect |
| `responseMs` | 5000 | time without receiving an expected answer; other packets do not extend it |
| `pipeline` | 32 | requests in flight in one `callMany` |
| `maxResponseBytes` | 8388608 | largest packet accepted |
| `breakerFailures` | 5 | consecutive failures, among all PHP processes, that pause a daemon |
| `breakerSeconds` | 2 | pause before one new attempt |

Endpoints are IP addresses, because resolving a host name has no time limit. Each PHP process keeps one connection per daemon, so the number of PHP-FPM workers is the number of connections to `gamedbd`.

## HTTP

Point the web server to `public/`, copy `config/pwapi.example.php` to `config/pwapi.php` and create a token (`php -r "echo bin2hex(random_bytes(32));"`):

```php
'tokens' => [
    'the generated token' => ['role/getRoleData', 'mail/*'],
],
```

```bash
curl -H 'Authorization: Bearer TOKEN' -d '{"roleid":1024}' http://127.0.0.1/role/getRoleData
curl -H 'Authorization: Bearer TOKEN' -d '{"id":1024}' http://127.0.0.1/rpc/GetRoleBase
```

The address is `/group/operation` and the body has the arguments by name. `/rpc/Name` reaches any call. A token uses only what its list allows; `*` allows everything, including deleting accounts. The daemons have no authentication of their own: keep their ports closed to the internet and serve this API through HTTPS.

## Speed

Measured on a notebook with 16 threads, reading a complete role of 25 KB from a test daemon on the same computer, with PHP 8.5 and OPcache:

| | Requests per second | 99% answered within |
|---|---|---|
| library, 1 process | 3,800 | 0.4 ms |
| library, 8 processes | 19,900 | 0.7 ms |
| HTTP, 8 processes | 6,600 | 2.5 ms |

This is the cost of PWApi. In production the limit is the disk and the threads of `gamedbd`.

## Command line

```bash
vendor/bin/pwapi list
vendor/bin/pwapi describe GRoleBase --version=99
vendor/bin/pwapi decode RoleId 00000400
```

## License

MIT
