<?php

declare(strict_types=1);

use PWApi\Exceptions\ConnectionException;
use PWApi\Exceptions\NoResponseException;
use PWApi\Exceptions\ServerErrorException;

$api = require __DIR__ . '/bootstrap.php';

if ($argc !== 4)
{
    exit("Usage: php send-mail.php <roleid> <itemid> <count>\n");
}

[, $roleid, $itemid, $count] = array_map(intval(...), $argv);
$item = ['id' => $itemid, 'count' => $count, 'max_count' => $count];

try
{
    $api->mail->sysSendMail($roleid, 'Reward', 'Thank you for playing', $item, 1000);
    echo "Sent.\n";
}
catch (ServerErrorException $exception)
{
    echo "Refused by the server: $exception->error.\n";
}
catch (ConnectionException)
{
    echo "Nothing was sent. It is safe to try again.\n";
}
catch (NoResponseException)
{
    echo "It may have been delivered. Check the mailbox before sending again.\n";
}
