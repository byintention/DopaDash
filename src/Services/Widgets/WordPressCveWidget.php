<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;
use App\Services\WordPressCve\CacheStore;

class WordPressCveWidget implements WidgetInterface
{
    private const WIDGET_KEY = 'widget-wordpresscve';
    private const DEFAULT_THRESHOLD = 8.0;

    private $db;
    private array $config;
    private CacheStore $store;

    public function __construct(?CacheStore $store = null, ?array $config = null)
    {
        global $dashboardDB;
        $this->db = $dashboardDB;
        $this->config = $config ?? self::loadConfig();
        $this->store = $store ?? new CacheStore(
            (string) ($this->config['cache_dir'] ?? dirname(__DIR__, 3) . '/storage/cache/wp-vulns')
        );
    }

    public function getName(): string
    {
        return self::WIDGET_KEY;
    }

    public function getDisplayName(): string
    {
        return 'WordPress CVE';
    }

    public function getData(): array
    {
        $settings = $this->loadSettings();
        $widgetInfo = $this->widgetInfo();

        if (
            trim((string) ($this->config['mainwp_url'] ?? '')) === ''
            || trim((string) ($this->config['mainwp_api_key'] ?? '')) === ''
        ) {
            return $this->withoutReport(false, $settings, $widgetInfo, null);
        }

        $report = $this->store->readReport();
        $state = $this->store->readState();
        $lastError = isset($state['last_error']) && $state['last_error'] !== ''
            ? (string) $state['last_error']
            : null;

        if ($report === null || !is_array($report['exposures'] ?? null)) {
            return $this->withoutReport(true, $settings, $widgetInfo, $lastError);
        }

        $exposures = [];
        $exposedSites = [];
        $critical = 0;

        foreach ($report['exposures'] as $exposure) {
            if (!is_array($exposure)) {
                continue;
            }

            $score = is_numeric($exposure['score'] ?? null) ? (float) $exposure['score'] : 0.0;
            if ($score < $settings['threshold']) {
                continue;
            }

            $hits = [];
            foreach (is_array($exposure['hits'] ?? null) ? $exposure['hits'] : [] as $hit) {
                if (!is_array($hit)) {
                    continue;
                }

                if (!$settings['include_inactive'] && empty($hit['active'])) {
                    continue;
                }

                $hits[] = $hit;
                $key = !empty($hit['site_id'])
                    ? (string) $hit['site_id']
                    : (string) ($hit['name'] ?? '') . '|' . (string) ($hit['url'] ?? '');
                $exposedSites[$key] = true;
            }

            if ($hits === []) {
                continue;
            }

            $exposure['score'] = $score;
            $exposure['hits'] = $hits;
            $exposures[] = $exposure;

            if ($score >= 9.0) {
                $critical++;
            }
        }

        $issues = is_array($report['issues'] ?? null) ? $report['issues'] : [];
        $generatedAt = (string) ($report['generated_at'] ?? '');
        $inventoryFetchedAt = (string) ($report['inventory_fetched_at'] ?? '');

        return [
            'configured' => true,
            'generated_at' => $generatedAt,
            'inventory_fetched_at' => $inventoryFetchedAt,
            'settings' => $settings,
            'exposures' => $exposures,
            'summary' => [
                'pairs' => count($exposures),
                'critical' => $critical,
                'exposed_sites' => count($exposedSites),
                'total_sites' => (int) ($report['sites_count'] ?? 0),
                'plugin_installs' => (int) ($report['plugin_installs'] ?? 0),
            ],
            'warnings' => $this->warnings($issues, $inventoryFetchedAt),
            'last_error' => $lastError,
            'widget_info' => $widgetInfo,
        ];
    }

    private function loadSettings(): array
    {
        $settings = [
            'threshold' => self::DEFAULT_THRESHOLD,
            'include_inactive' => true,
        ];
        $userId = $_SESSION['user_id'] ?? null;

        if (!$userId || !$this->db) {
            return $settings;
        }

        $stored = $this->db->getWidgetData($userId, self::WIDGET_KEY, 'settings.json');
        if ($stored === false || $stored === null) {
            return $settings;
        }

        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;
        if (!is_array($decoded)) {
            return $settings;
        }

        if (isset($decoded['threshold']) && is_numeric($decoded['threshold'])) {
            $settings['threshold'] = max(0.0, min(10.0, (float) $decoded['threshold']));
        }

        if (array_key_exists('include_inactive', $decoded)) {
            $value = filter_var($decoded['include_inactive'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($value !== null) {
                $settings['include_inactive'] = $value;
            }
        }

        return $settings;
    }

    private function withoutReport(bool $configured, array $settings, array $widgetInfo, ?string $lastError): array
    {
        return [
            'configured' => $configured,
            'generated_at' => null,
            'inventory_fetched_at' => null,
            'settings' => $settings,
            'exposures' => [],
            'summary' => [
                'pairs' => 0,
                'critical' => 0,
                'exposed_sites' => 0,
                'total_sites' => 0,
                'plugin_installs' => 0,
            ],
            'warnings' => [],
            'last_error' => $lastError,
            'widget_info' => $widgetInfo,
        ];
    }

    private function warnings(array $issues, string $inventoryFetchedAt): array
    {
        $warnings = [];

        if (!empty($issues['inventory_refresh_failed'])) {
            $warnings[] = $inventoryFetchedAt !== ''
                ? 'Inventory refresh failed; using data from ' . $inventoryFetchedAt . '.'
                : 'Inventory refresh failed; using the previous inventory.';
        }

        $unreadable = (int) ($issues['unreadable_sites'] ?? 0);
        if ($unreadable > 0) {
            $warnings[] = $unreadable . ' site' . ($unreadable === 1 ? '' : 's') . ' unreadable.';
        }

        $lookupErrors = (int) ($issues['lookup_errors'] ?? 0);
        if ($lookupErrors > 0) {
            $warnings[] = $lookupErrors . ' plugin lookup' . ($lookupErrors === 1 ? '' : 's') . ' failed.';
        }

        $degraded = is_array($issues['degraded_slugs'] ?? null) ? count($issues['degraded_slugs']) : 0;
        if ($degraded > 0) {
            $warnings[] = $degraded . ' plugin lookup' . ($degraded === 1 ? '' : 's') . ' served from cache.';
        }

        return $warnings;
    }

    private function widgetInfo(): array
    {
        return [
            'name' => 'WordPress CVE',
            'description' => 'Plugin vulnerabilities across the sites managed in MainWP',
            'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.751A11.959 11.959 0 0 1 12 2.714Z"/></svg>',
        ];
    }

    private static function loadConfig(): array
    {
        $config = require __DIR__ . '/../../../config/app.php';

        return is_array($config['wordpress_cve'] ?? null) ? $config['wordpress_cve'] : [];
    }
}
