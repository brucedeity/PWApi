<?php

declare(strict_types=1);

use PWApi\Http\Gateway;
use PWApi\PWApi;

require __DIR__ . '/../../vendor/autoload.php';

$settings = require (string) getenv('PWAPI_CONFIG');

(new Gateway(PWApi::fromArray($settings['server']), $settings['tokens']))->handle($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['HTTP_AUTHORIZATION'] ?? '', (string) file_get_contents('php://input'))->emit();
