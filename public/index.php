<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PWApi\Http\Gateway;
use PWApi\PWApi;

$settings = require __DIR__ . '/../config/pwapi.php';
$gateway = new Gateway(PWApi::fromArray($settings['server']), $settings['tokens']);

$gateway->handle($_SERVER['REQUEST_METHOD'], (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $_SERVER['HTTP_AUTHORIZATION'] ?? '', (string) file_get_contents('php://input'))->emit();
