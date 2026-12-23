<?php

declare(strict_types=1);

if ($argc !== 4)
{
    exit("Usage: php http-client.php <address> <token> <roleid>\n");
}

[, $address, $token, $roleid] = $argv;

$context = stream_context_create(['http' =>
[
    'method' => 'POST',
    'header' => "Authorization: Bearer $token\r\nContent-Type: application/json",
    'content' => json_encode(['roleid' => (int) $roleid], JSON_THROW_ON_ERROR),
    'timeout' => 10,
    'ignore_errors' => true,
]]);

$body = file_get_contents("$address/role/getRoleBase", false, $context);

if ($body === false)
{
    exit("The API did not answer.\n");
}

$answer = json_decode($body, true, flags: JSON_THROW_ON_ERROR);

echo $answer['result']['name'] ?? $answer['error']['message'], "\n";
