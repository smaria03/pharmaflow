<?php

declare(strict_types=1);

// PHPUnit bootstrap. Uses Composer's autoloader (which also loads src/helpers.php).
// Deliberately does NOT include src/bootstrap.php: no session, no headers, no error page in tests.

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set(APP_TIMEZONE);

$configFile = dirname(__DIR__) . '/config.local.php';
if (is_file($configFile)) {
    config_set(require $configFile);
}
