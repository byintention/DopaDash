#!/usr/bin/env php
<?php
/**
 * Create a dashboard user from the command line.
 *
 * Usage: php bin/create-user.php <username> <email> <password>
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require_once __DIR__ . '/../secure/database.php';

$username = $argv[1] ?? null;
$email = $argv[2] ?? null;
$password = $argv[3] ?? null;

if ($username === null || $email === null || $password === null) {
    fwrite(STDERR, "Usage: php bin/create-user.php <username> <email> <password>\n");
    exit(1);
}

if (strlen($password) < SecureDashboardDB::MIN_PASSWORD_LENGTH) {
    fwrite(STDERR, 'Password must be at least ' . SecureDashboardDB::MIN_PASSWORD_LENGTH . " characters\n");
    exit(1);
}

if (hash_equals(SecureDashboardDB::BOOTSTRAP_ADMIN_PASSWORD, $password)) {
    fwrite(STDERR, "Choose a password other than the bootstrap default\n");
    exit(1);
}

$dbPath = getenv('DASHBOARD_DB_PATH');
$db = $dbPath !== false && $dbPath !== ''
    ? new SecureDashboardDB($dbPath)
    : new SecureDashboardDB();

$userId = $db->createUser($username, $password, $email);
if ($userId === false) {
    fwrite(STDERR, "Failed to create user (username or email may already exist)\n");
    exit(1);
}

echo "Created user #$userId: $username\n";
