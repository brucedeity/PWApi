<?php

declare(strict_types=1);

use PWApi\Protocol\Daemon;

return
[
    'server' =>
    [
        'protocols_version' => 156,
        'extensions' => [],
        'endpoints' =>
        [
            Daemon::GAMEDBD => '127.0.0.1:29400',
            Daemon::GDELIVERYD => '127.0.0.1:29100',
            Daemon::GPROVIDER => '127.0.0.1:29300',
        ],
        'limits' =>
        [
            'connectMs' => 500,
            'responseMs' => 5000,
            'pipeline' => 32,
        ],
    ],
    'tokens' =>
    [
    ],
];
