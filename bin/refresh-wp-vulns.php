#!/usr/bin/env php
<?php
/**
 * Refresh the WordPress CVE widget report.
 *
 * Usage: php bin/refresh-wp-vulns.php
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require_once __DIR__ . '/../vendor/autoload.php';

use App\Services\WordPressCve\CacheStore;
use App\Services\WordPressCve\MainWpClient;
use App\Services\WordPressCve\ReportBuilder;
use App\Services\WordPressCve\SyncService;
use App\Services\WordPressCve\WpVulnerabilityClient;
use Dotenv\Dotenv;

if (is_file(__DIR__ . '/../.env')) {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
}

$config = require __DIR__ . '/../config/app.php';
$cveConfig = is_array($config['wordpress_cve'] ?? null) ? $config['wordpress_cve'] : [];
$mainwpUrl = trim((string) ($cveConfig['mainwp_url'] ?? ''));
$mainwpKey = trim((string) ($cveConfig['mainwp_api_key'] ?? ''));

if ($mainwpUrl === '' || $mainwpKey === '') {
    fwrite(STDERR, "WordPress CVE refresh is not configured. Set MAINWP_URL and MAINWP_API_KEY in .env.\n");
    exit(1);
}

try {
    $store = new CacheStore((string) $cveConfig['cache_dir']);
    $mainWp = new MainWpClient($mainwpUrl, $mainwpKey);
    $vulnerabilities = new WpVulnerabilityClient($store, null, null, (int) ($cveConfig['plugin_cache_ttl'] ?? 86400));
    $service = new SyncService($mainWp, $vulnerabilities, $store, new ReportBuilder());
    $result = $service->sync();
} catch (Throwable $e) {
    fwrite(STDERR, 'WordPress CVE refresh failed: ' . $e->getMessage() . "\n");
    exit(1);
}

if (!empty($result['locked'])) {
    echo "WordPress CVE refresh is already running.\n";
    exit(0);
}

if (empty($result['ok'])) {
    fwrite(STDERR, 'WordPress CVE refresh failed: ' . ($result['error'] ?? 'unknown error') . "\n");
    exit(1);
}

$summary = $result['summary'] ?? [];
printf(
    "WordPress CVE report refreshed: %d exposure(s) across %d of %d site(s), %d plugin install(s).\n",
    (int) ($summary['exposures'] ?? 0),
    (int) ($summary['exposed_sites'] ?? 0),
    (int) ($summary['sites'] ?? 0),
    (int) ($summary['plugin_installs'] ?? 0)
);

$notes = [];
if (!empty($summary['inventory_refresh_failed'])) {
    $notes[] = 'inventory refresh failed, previous inventory used';
}
if (($summary['unreadable_sites'] ?? 0) > 0) {
    $notes[] = (int) $summary['unreadable_sites'] . ' site(s) unreadable';
}
if (($summary['lookup_errors'] ?? 0) > 0) {
    $notes[] = (int) $summary['lookup_errors'] . ' plugin lookup(s) failed';
}
if (($summary['degraded'] ?? 0) > 0) {
    $notes[] = (int) $summary['degraded'] . ' plugin lookup(s) served from cache';
}

if ($notes !== []) {
    echo 'Notes: ' . implode('; ', $notes) . ".\n";
}
