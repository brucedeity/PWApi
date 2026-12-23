# Adapting PWApi to a custom server

The official protocol, up to 156, is closed and generated: `data/protocol.php` is never edited by hand. Everything specific to a server lives in an **extension**, a class that declares only what is different. It works on any `protocols_version`: a server based on 152 or 153 with its own changes needs an extension as much as one on 172.

## Where it lives

- In a clone or fork: `extensions/<Server>/`, with the namespace `PWApi\Extensions\<Server>`.
- In your own project or Composer package: any namespace. PWApi stays as a dependency and keeps receiving updates.

```
extensions/MyServer/
  MyServerExtension.php       what changes in the protocol
  LotteryOperations.php       operations with the new packets, when there are any
tests/Extensions/
  MyServerExtensionTest.php
```

[`extensions/Example`](../extensions/Example) is a complete one, about a server that does not exist. Copy it to start.

## What it can change

```php
final class MyServerExtension implements ServerExtension
{
    public function register(ProtocolBuilder $protocol): void
    {
        $protocol->addField('GRolePocket', new Field('buyback', 'GRoleInventory[]'), after: 'reserved2');
    }

    public function operations(): array
    {
        return [];
    }
}
```

| Method | Use |
|---|---|
| `addField($structure, $field, after: $name)` | a new field; without `after` it goes to the end |
| `replaceField($structure, $name, $field)` | a reserved field that gained a meaning, or changed type |
| `removeField($structure, $name)` | a field the server does not send |
| `addStructure($name, ...$fields)` | a new structure |
| `addCall(new Call(...))`, `replaceCall(new Call(...))` | a new RPC, or an official one with other types or number |
| `addMessage(new Message(...), ...$fields)` | a new message |
| `setMaxSize($packet, $bytes)` | a server compiled with a larger limit |
| `addError($code, $name)` | a new `retcode` |

The structure name in `addField`, `replaceField` and `removeField` can also be a message.

Types: `int8`, `uint8`, `int16`, `uint16`, `int32`, `uint32`, `int64`, `bool`, `float32`, `float64`, `octets`, `text`, the name of a structure, or any of them followed by `[]`.

A field that exists only in some builds of your server uses `since` and `until` (`until` is the first build without it), or a condition on `$protocol->version->build`:

```php
new Field('wardrobe', 'octets', since: 160)
```

Register it in the settings. Several extensions are applied in order, so what is shared by many servers can be one extension and what is yours another:

```php
'protocols_version' => 172,
'extensions' => [SharedExtension::class, MyServerExtension::class],
```

## Operations

`operations()` returns groups of methods. A new name creates a group, available in `$api->operations('lottery')` and in HTTP as `/lottery/...`. An official name (`role`, `user`, `faction`, `mail`, `chat`, `gameMaster`) replaces that group, and the class must extend the official one, so existing code keeps working.

A daemon that only your server has is just a new name: use it in the `Call` and in `endpoints`.

## Rules

1. Take the layout from the marshal code of the server, or from captured bytes. Never guess: a wrong field written by `putRoleData` damages the role.
2. Use the names of the server code, for packets, fields and errors.
3. Declare only the difference. Do not copy an official structure to change one field.
4. Do not edit `data/`, `src/` or `extensions/Example` for one server. When an extension cannot express something, the missing feature belongs in `ProtocolBuilder`, for everyone.
5. Every extension has a test that extends `PWApi\Testing\ExtensionTestCase` (it writes and reads back every layout) and compares at least one changed structure with bytes from the real server.

Conflicts are refused when the API starts, with the reason: a repeated packet number or name, an unknown type, a repeated field, a field that does not exist in that build.

## Checking against the real server

`decode` reads captured bytes and confirms that they are written back identically:

```bash
bin/pwapi describe GRolePocket --version=172 --extension='PWApi\Extensions\MyServer\MyServerExtension'
bin/pwapi decode GRolePocket 0000... --version=172 --extension='PWApi\Extensions\MyServer\MyServerExtension'
```

When the server sends more or fewer bytes than declared, reading fails with the name of the field or the number of bytes left, instead of returning shifted values. Test reads first, then writes on a copy of the database.
