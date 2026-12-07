<?php

use App\Models\ActivityLog;
use Illuminate\Http\Request;

$run = getenv('BROWSER_AUDIT_RUN');
if (getenv('APP_ENV') !== 'testing' || ! is_string($run) || ! preg_match('/\A[a-f0-9]{64}\z/', $run)) {
    http_response_code(503);

    return;
}

$publicPath = getcwd();
$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
if ($path !== '/' && is_file($publicPath.$path)) {
    return false;
}

define('LARAVEL_START', microtime(true));
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';

$cookie = $_COOKIE['navidad_browser_audit'] ?? null;
if (is_string($cookie) && hash_equals($run, $cookie)) {
    $app->booted(function () use ($run): void {
        ActivityLog::creating(function (ActivityLog $entry) use ($run): void {
            $entry->metadata = [...($entry->metadata ?? []), 'browser_test_run' => $run];
        });
    });
}

$app->handleRequest(Request::capture());
