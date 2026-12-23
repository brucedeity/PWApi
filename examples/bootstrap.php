<?php

declare(strict_types=1);

use PWApi\PWApi;

require __DIR__ . '/../vendor/autoload.php';

$settings = require getenv('PWAPI_CONFIG') ?: __DIR__ . '/../config/pwapi.php';

return PWApi::fromArray($settings['server']);
