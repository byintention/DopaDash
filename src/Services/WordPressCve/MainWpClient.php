<?php
namespace App\Services\WordPressCve;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Reads sites and installed plugins from the MainWP Dashboard REST API.
 */
class MainWpClient
{
    private string $apiBase;
    private string $apiKey;
    /** @var callable */
    private $http;
    /** @var callable */
    private $sleeper;

    public function __construct(
        string $dashboardUrl,
        string $apiKey,
        ?callable $http = null,
        ?callable $sleeper = null
    ) {
        $dashboardUrl = rtrim(trim($dashboardUrl), '/');
        if ($dashboardUrl === '' || !filter_var($dashboardUrl, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('A valid MainWP dashboard URL is required');
        }

        $scheme = strtolower((string) parse_url($dashboardUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('The MainWP dashboard URL must use HTTP or HTTPS');
        }

        $this->apiBase = $dashboardUrl . '/index.php?rest_route=/mainwp/v2';
        $this->apiKey = trim($apiKey);
        $this->http = $http ?? static fn (string $url, array $headers, int $timeout): array
            => (new HttpClient())->request($url, $headers, $timeout);
        $this->sleeper = $sleeper ?? static function (int $milliseconds): void {
            usleep($milliseconds * 1000);
        };
    }

    public function fetchInventory(): array
    {
        $sites = $this->fetchPages('/sites', 50);
        $inventory = [];

        foreach ($sites as $site) {
            if (!is_array($site)) {
                continue;
            }

            $siteId = trim((string) ($site['id'] ?? ''));
            $url = trim((string) ($site['url'] ?? ''));
            $name = trim((string) ($site['name'] ?? ''));
            $record = [
                'id' => $siteId,
                'name' => $name !== '' ? $name : $url,
                'url' => $url,
                'status' => (string) ($site['status'] ?? ''),
                'plugins' => [],
                'error' => null,
            ];

            if ($siteId === '') {
                $record['error'] = 'missing site id';
                $inventory[] = $record;
                continue;
            }

            try {
                $plugins = $this->fetchPages('/sites/' . rawurlencode($siteId) . '/plugins', 200);
                foreach ($plugins as $plugin) {
                    if (!is_array($plugin)) {
                        continue;
                    }

                    $slug = PluginSlug::normalize($plugin['slug'] ?? null);
                    if ($slug === null) {
                        continue;
                    }

                    $record['plugins'][$slug] = [
                        'version' => (string) ($plugin['version'] ?? ''),
                        'active' => (int) ($plugin['active'] ?? 0),
                        'name' => (string) ($plugin['name'] ?? ''),
                    ];
                }
            } catch (Throwable $e) {
                $record['error'] = mb_substr($e->getMessage(), 0, 160);
            }

            $inventory[] = $record;
        }

        return $inventory;
    }

    private function fetchPages(string $path, int $perPage): array
    {
        $items = [];
        $page = 1;
        $total = null;

        while ($page <= 500) {
            $payload = $this->getJson($path, ['per_page' => $perPage, 'page' => $page]);
            $data = $payload['data'] ?? null;

            if (!is_array($data) || $data === []) {
                break;
            }

            $items = array_merge($items, array_values($data));

            if (isset($payload['total']) && is_numeric($payload['total'])) {
                $total = (int) $payload['total'];
            }

            if ($total !== null && count($items) >= $total) {
                break;
            }

            if ($total === null && count($data) < $perPage) {
                break;
            }

            $page++;
        }

        if ($page > 500) {
            throw new RuntimeException('MainWP pagination limit reached for ' . $path);
        }

        return $items;
    }

    private function getJson(string $path, array $query): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('MainWP API key is not configured');
        }

        $url = $this->apiBase . $path;
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $response = ($this->http)(
            $url,
            ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json'],
            60
        );
        ($this->sleeper)(150);

        if (($response['status'] ?? 0) !== 200) {
            throw new RuntimeException('MainWP API returned HTTP ' . (int) ($response['status'] ?? 0));
        }

        try {
            $payload = json_decode((string) ($response['body'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException('MainWP API returned invalid JSON', 0, $e);
        }

        if (!is_array($payload)) {
            throw new RuntimeException('MainWP API returned an unexpected response');
        }

        return $payload;
    }
}
