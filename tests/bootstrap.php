<?php
/**
 * PHPUnit bootstrap — isolated from production SQLite and PHP sessions.
 */

define('APP_ENV', 'testing');

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Composer autoload missing. Run `composer install`.\n");
    exit(1);
}
require_once $autoload;

$_SESSION = [];
$_GET = [];
$_POST = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
