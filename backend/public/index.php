<?php

declare(strict_types=1);

// Single entry point for every API request (Apache FallbackResource or `php -S ... public/index.php`).
require __DIR__ . '/../vendor/autoload.php';

$app = new App\App(App\Config::fromEnvironment(__DIR__ . '/../.env'));
$app->handle(App\Http\Request::fromGlobals())->send();
