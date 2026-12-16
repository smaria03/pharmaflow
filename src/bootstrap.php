<?php

declare(strict_types=1);

/**
 * Included at the top of every page in public/. Works without vendor/ (the FEUP server has no Composer):
 * loads config, sets error handling and timezone, registers the autoloader, starts the session.
 */

define('APP_ROOT', dirname(__DIR__));

// Autoloader: PharmaFlow\Model\OrderStatus -> src/Model/OrderStatus.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'PharmaFlow\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require_once __DIR__ . '/helpers.php';

$configFile = APP_ROOT . '/config.local.php';
if (!is_file($configFile)) {
    http_response_code(500);
    if (defined('PHARMAFLOW_API')) {
        header('Content-Type: application/json; charset=utf-8');
        exit('{"error":{"code":"internal_error","message":"Something went wrong. Please try again later."}}');
    }
    exit('PharmaFlow is not configured: copy config.example.php to config.local.php and fill it in.');
}
config_set(require $configFile);

date_default_timezone_set(APP_TIMEZONE);

// Errors: shown only in dev, always logged. Warnings and notices become exceptions.
$isDev = config('env') === 'dev';
error_reporting(E_ALL);
// The API never prints PHP errors (fatal errors bypass the JSON handler), not even in dev (security review A3).
ini_set('display_errors', $isDev && !defined('PHARMAFLOW_API') ? '1' : '0');
ini_set('log_errors', '1');
// Logged stack traces never carry argument values (e.g. passwords); set here, not left to php.ini.
ini_set('zend.exception_ignore_args', '1');

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e) use ($isDev): void {
    error_log((string) $e);
    if (defined('PHARMAFLOW_API')) {
        // REST API (ADR-019): the shared error shape, never a stack trace
        PharmaFlow\Api\JsonResponse::error(500, 'internal_error', 'Something went wrong. Please try again later.');
        return;
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if ($isDev) {
        echo '<pre>' . e((string) $e) . '</pre>';
        return;
    }
    try {
        render('error', ['title' => 'Something went wrong']);
    } catch (Throwable) {
        echo 'Something went wrong. Please try again later.';
    }
});

// Session: cookie not readable by JS, not sent cross-site, Secure on HTTPS.
// The REST API (public/api/v1/, ADR-019) is authenticated by X-API-Key and never starts a session.
if (PHP_SAPI !== 'cli' && !defined('PHARMAFLOW_API') && session_status() === PHP_SESSION_NONE) {
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    session_name('PHARMAFLOW');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    // Keep session files at least as long as the longest idle timeout (30 min, SPEC section 4);
    // the PHP default of 24 min would end pharmacist/admin sessions early.
    ini_set('session.gc_maxlifetime', '1800');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}
