<?php

use App\Services\WordPressCve\CacheStore;
use App\Services\WordPressCve\MainWpClient;
use App\Services\WordPressCve\WpVulnerabilityClient;
use PHPUnit\Framework\TestCase;

class WordPressCveClientsTest extends TestCase
{
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $directory) {
            $this->removeDirectory($directory);
        }
        $this->tempDirs = [];
    }

    public function testMainWpClientPaginatesSitesAndPlugins(): void
    {
        $requests = [];
        $http = function (string $url, array $headers, int $timeout) use (&$requests): array {
            $requests[] = ['url' => $url, 'headers' => $headers];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $route = (string) ($query['rest_route'] ?? '');
            $page = (int) ($query['page'] ?? 1);

            if ($route === '/mainwp/v2/sites') {
                return $this->jsonResponse([
                    'data' => [['id' => 7, 'name' => 'Site Seven', 'url' => 'https://seven.test', 'status' => 'active']],
                    'total' => 1,
                ]);
            }

            if ($route === '/mainwp/v2/sites/7/plugins' && $page === 1) {
                return $this->jsonResponse([
                    'data' => [['slug' => 'Akismet/akismet.php', 'version' => '5.0', 'active' => 1, 'name' => 'Akismet']],
                    'total' => 2,
                ]);
            }

            if ($route === '/mainwp/v2/sites/7/plugins' && $page === 2) {
                return $this->jsonResponse([
                    'data' => [['slug' => 'wordpress-seo', 'version' => '22.0', 'active' => 0, 'name' => 'Yoast SEO']],
                    'total' => 2,
                ]);
            }

            return ['status' => 404, 'body' => '{}'];
        };

        $client = new MainWpClient('https://mainwp.test/', 'secret-key', $http, static function (): void {});
        $inventory = $client->fetchInventory();

        $this->assertCount(1, $inventory);
        $this->assertSame('7', $inventory[0]['id']);
        $this->assertSame('Site Seven', $inventory[0]['name']);
        $this->assertNull($inventory[0]['error']);
        $this->assertArrayHasKey('akismet', $inventory[0]['plugins']);
        $this->assertSame('5.0', $inventory[0]['plugins']['akismet']['version']);
        $this->assertSame(1, $inventory[0]['plugins']['akismet']['active']);
        $this->assertArrayHasKey('wordpress-seo', $inventory[0]['plugins']);
        $this->assertSame(0, $inventory[0]['plugins']['wordpress-seo']['active']);

        $this->assertStringContainsString(
            'rest_route=/mainwp/v2/sites&per_page=50&page=1',
            $requests[0]['url']
        );
        $this->assertContains('Authorization: Bearer secret-key', $requests[0]['headers']);
    }

    public function testMainWpClientKeepsGoingWhenOneSiteFails(): void
    {
        $http = function (string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $route = (string) ($query['rest_route'] ?? '');

            if ($route === '/mainwp/v2/sites') {
                return $this->jsonResponse([
                    'data' => [
                        ['id' => 1, 'name' => 'Good', 'url' => 'https://good.test'],
                        ['id' => 2, 'name' => 'Bad', 'url' => 'https://bad.test'],
                    ],
                    'total' => 2,
                ]);
            }

            if ($route === '/mainwp/v2/sites/1/plugins') {
                return $this->jsonResponse([
                    'data' => [['slug' => 'akismet/akismet.php', 'version' => '5.0', 'active' => 1]],
                    'total' => 1,
                ]);
            }

            return ['status' => 500, 'body' => '{}'];
        };

        $client = new MainWpClient('https://mainwp.test', 'key', $http, static function (): void {});
        $inventory = $client->fetchInventory();

        $this->assertCount(2, $inventory);
        $this->assertNull($inventory[0]['error']);
        $this->assertArrayHasKey('akismet', $inventory[0]['plugins']);
        $this->assertSame('MainWP API returned HTTP 500', $inventory[1]['error']);
        $this->assertSame([], $inventory[1]['plugins']);
    }

    public function testVulnerabilityClientUsesFreshCacheThenFallsBackToStaleCache(): void
    {
        $store = $this->makeStore();
        $calls = 0;
        $responses = [
            ['status' => 200, 'body' => json_encode([
                'error' => 0,
                'data' => ['vulnerability' => [['uuid' => 'first']]],
            ])],
            ['status' => 503, 'body' => '{}'],
        ];
        $http = function () use (&$calls, $responses): array {
            $response = $responses[$calls] ?? ['status' => 500, 'body' => '{}'];
            $calls++;
            return $response;
        };

        $client = new WpVulnerabilityClient($store, $http, static function (): void {}, 86400);
        $first = $client->fetch('akismet', 1000);
        $this->assertSame([['uuid' => 'first']], $first['vulns']);
        $this->assertNull($first['error']);

        $fresh = $client->fetch('akismet', 2000);
        $this->assertSame([['uuid' => 'first']], $fresh['vulns']);
        $this->assertSame(1, $calls);

        $stale = $client->fetch('akismet', 100000);
        $this->assertSame([['uuid' => 'first']], $stale['vulns']);
        $this->assertTrue($stale['degraded']);
        $this->assertStringContainsString('HTTP 503', $stale['error']);
        $this->assertSame(2, $calls);
    }

    public function testVulnerabilityClientReportsFailureWithoutCache(): void
    {
        $store = $this->makeStore();
        $http = static fn (): array => ['status' => 500, 'body' => '{}'];
        $client = new WpVulnerabilityClient($store, $http, static function (): void {}, 86400);

        $result = $client->fetch('missing-plugin', 1000);

        $this->assertSame([], $result['vulns']);
        $this->assertFalse($result['degraded']);
        $this->assertStringContainsString('missing-plugin', $result['error']);
    }

    public function testCacheStoreRejectsOverlappingRefreshLocks(): void
    {
        $store = $this->makeStore();

        $this->assertTrue($store->acquireLock());
        $secondStore = new CacheStore($store->getBaseDir());
        $this->assertFalse($secondStore->acquireLock());
        $store->releaseLock();

        $this->assertTrue($secondStore->acquireLock());
        $secondStore->releaseLock();
    }

    private function jsonResponse(array $payload): array
    {
        return ['status' => 200, 'body' => json_encode($payload)];
    }

    private function makeStore(): CacheStore
    {
        $directory = sys_get_temp_dir() . '/dopadash-wpcve-' . bin2hex(random_bytes(6));
        $this->tempDirs[] = $directory;

        return new CacheStore($directory);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
