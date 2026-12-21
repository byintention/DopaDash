<?php
namespace App\Services\WordPressCve;

use Throwable;

/**
 * Runs one inventory refresh and vulnerability lookup, then writes a report snapshot.
 */
class SyncService
{
    private MainWpClient $mainWp;
    private WpVulnerabilityClient $vulnerabilities;
    private CacheStore $store;
    private ReportBuilder $builder;
    /** @var callable */
    private $now;

    public function __construct(
        MainWpClient $mainWp,
        WpVulnerabilityClient $vulnerabilities,
        CacheStore $store,
        ReportBuilder $builder,
        ?callable $now = null
    ) {
        $this->mainWp = $mainWp;
        $this->vulnerabilities = $vulnerabilities;
        $this->store = $store;
        $this->builder = $builder;
        $this->now = $now ?? static fn (): int => time();
    }

    public function sync(): array
    {
        if (!$this->store->acquireLock()) {
            return [
                'ok' => false,
                'locked' => true,
                'error' => 'A WordPress CVE refresh is already running',
            ];
        }

        try {
            return $this->runSync();
        } catch (Throwable $e) {
            $message = $this->shortError($e->getMessage());
            $this->recordFailure($message);

            return [
                'ok' => false,
                'locked' => false,
                'error' => $message,
            ];
        } finally {
            $this->store->releaseLock();
        }
    }

    private function runSync(): array
    {
        $now = ($this->now)();
        $generatedAt = $this->isoTime($now);
        $previousInventory = $this->store->readInventory();
        $inventoryRefreshFailed = false;

        try {
            $sites = $this->mainWp->fetchInventory();
            $inventoryFetchedAt = $generatedAt;
            $this->store->writeInventory([
                'fetched_at' => $inventoryFetchedAt,
                'sites' => $sites,
            ]);
        } catch (Throwable $e) {
            $previousSites = is_array($previousInventory['sites'] ?? null) ? $previousInventory['sites'] : null;
            if ($previousSites === null) {
                $message = 'inventory pull failed: ' . $this->shortError($e->getMessage());
                $this->recordFailure($message);
                return [
                    'ok' => false,
                    'locked' => false,
                    'error' => $message,
                ];
            }

            $sites = array_values(array_filter($previousSites, 'is_array'));
            $inventoryFetchedAt = (string) ($previousInventory['fetched_at'] ?? '');
            $inventoryRefreshFailed = true;
        }

        $unreadableSites = 0;
        $slugs = [];

        foreach ($sites as $site) {
            if (!is_array($site)) {
                continue;
            }

            if (!empty($site['error'])) {
                $unreadableSites++;
            }

            if (is_array($site['plugins'] ?? null)) {
                foreach (array_keys($site['plugins']) as $slug) {
                    $slugs[$slug] = true;
                }
            }
        }

        $slugList = array_keys($slugs);
        sort($slugList);
        $vulnerabilitiesBySlug = [];
        $lookupErrors = [];
        $degradedSlugs = [];

        foreach ($slugList as $slug) {
            $result = $this->vulnerabilities->fetch((string) $slug, $now);
            $vulnerabilitiesBySlug[$slug] = is_array($result['vulns'] ?? null) ? $result['vulns'] : [];

            if (!empty($result['error'])) {
                $lookupErrors[] = (string) $result['error'];
            }
            if (!empty($result['degraded'])) {
                $degradedSlugs[] = $slug;
            }
        }

        $checked = count($slugList);
        if ($checked > 0 && count($lookupErrors) >= $checked) {
            $message = $this->shortError('no vulnerability responses: ' . ($lookupErrors[0] ?? 'unknown error'));
            $this->recordFailure($message);

            return [
                'ok' => false,
                'locked' => false,
                'error' => $message,
            ];
        }

        $exposures = $this->builder->build($sites, $vulnerabilitiesBySlug);
        $installs = 0;
        foreach ($sites as $site) {
            if (is_array($site) && is_array($site['plugins'] ?? null)) {
                $installs += count($site['plugins']);
            }
        }

        $report = [
            'schema' => 1,
            'generated_at' => $generatedAt,
            'inventory_fetched_at' => $inventoryFetchedAt,
            'sites_count' => count($sites),
            'plugin_installs' => $installs,
            'exposures' => $exposures,
            'issues' => [
                'unreadable_sites' => $unreadableSites,
                'lookup_errors' => count($lookupErrors),
                'degraded_slugs' => array_values(array_unique($degradedSlugs)),
                'inventory_refresh_failed' => $inventoryRefreshFailed,
            ],
        ];

        $this->store->writeReport($report);
        $this->store->writeState([
            'last_attempt_at' => $generatedAt,
            'last_ok_at' => $generatedAt,
            'last_error' => null,
        ]);

        $critical = 0;
        $exposedSites = [];
        foreach ($exposures as $exposure) {
            if ($exposure['score'] >= 9.0) {
                $critical++;
            }
            foreach ($exposure['hits'] as $hit) {
                $key = $hit['site_id'] !== '' ? $hit['site_id'] : $hit['name'] . '|' . $hit['url'];
                $exposedSites[$key] = true;
            }
        }

        return [
            'ok' => true,
            'locked' => false,
            'summary' => [
                'exposures' => count($exposures),
                'critical' => $critical,
                'exposed_sites' => count($exposedSites),
                'sites' => count($sites),
                'plugin_installs' => $installs,
                'checked_plugins' => $checked,
                'lookup_errors' => count($lookupErrors),
                'degraded' => count($degradedSlugs),
                'unreadable_sites' => $unreadableSites,
                'inventory_refresh_failed' => $inventoryRefreshFailed,
            ],
        ];
    }

    private function recordFailure(string $message): void
    {
        try {
            $now = ($this->now)();
            $state = $this->store->readState();
            $state['last_attempt_at'] = $this->isoTime($now);
            $state['last_error'] = $message;
            $this->store->writeState($state);
        } catch (Throwable) {
            // The caller still receives the original refresh failure.
        }
    }

    private function isoTime(int $timestamp): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }

    private function shortError(string $message): string
    {
        return mb_substr($message, 0, 240);
    }
}
