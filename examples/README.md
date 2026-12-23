# Examples

Copy `config/pwapi.example.php` to `config/pwapi.php`, set the addresses of the server and run:

| Example | |
|---|---|
| `php examples/show-role.php 1024` | reads a role: name, level, coins, position and equipment |
| `php examples/list-account-roles.php 32` | roles of an account |
| `php examples/online.php` | who is connected |
| `php examples/send-mail.php 1024 11208 1` | item and coins by mail, handling each kind of failure |
| `php examples/add-coins.php 1024 5000` | changes a role safely: only offline, and within the limit |
| `php examples/ranking.php 1024 1040 1056` | many roles through one connection |
| `php examples/broadcast.php "Event in 5 minutes"` | message to the whole server |
| `php examples/punish.php mute 1024 3600 "Spam"` | disconnects, mutes or blocks trades |
| `php examples/any-call.php GetFactionInfo '{"fid":1}'` | any RPC of the protocol, without a ready operation |
| `php examples/http-client.php http://127.0.0.1 TOKEN 1024` | a website using the HTTP API, without the library |

The server does not answer mutes and trade blocks, so `punish.php` lists the punishments saved in the database. A new one may take a moment to appear.

`add-coins`, `send-mail`, `broadcast` and `punish` change the server. Try them on a test server first.

For a custom server, see [`extensions/Example`](../extensions/Example) and the [guide](../docs/EXTENSIONS.md).
