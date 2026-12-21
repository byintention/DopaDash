<?php

use App\Services\WordPressCve\CacheStore;
use App\Services\WordPressCve\MainWpClient;
use App\Services\WordPressCve\ReportBuilder;
use App\Services\WordPressCve\SyncService;
use App\Services\WordPressCve\WpVulnerabilityClient;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SyncServiceTest extends TestCase
{
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $directory) {
            $this->removeDirectory($directory);
        }
        $this->tempDirs = [];
    }

    public function testSyncWritesAReportAndState(): void
    {
        $store = $this->makeStore();
        $mainWp = $this->mockMainWp([
            [
                'id' => '1',
                'name' => 'Alpha',
                'url' => 'https://alpha.test',
                'error' => null,
                'plugins' => ['example-plugin' => ['version' => '1.0.0', 'active' => 1, 'name' => 'Example']],
            ],
        ]);
        $vulnerabilities = $this->mockVulnerabilities([
            'example-plugin' => [
                'vulns' => [[
                    'uuid' => 'v1',
                    'name' => 'Example Plugin - RCE',
                    'operator' => ['max_version' => '2.0.0', 'max_operator' => 'lt'],
                    'impact' => ['cvss' => ['score' => 9.8, 'severity' => 'c']],
                ]],
                'error' => null,
                'degraded' => false,
            ],
        ]);

        $now = 1760000000;
        $service = new SyncService($mainWp, $vulnerabilities, $store, new ReportBuilder(), static fn (): int => $now);
        $result = $service->sync();

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['summary']['exposures']);
        $this->assertSame(1, $result['summary']['critical']);
        $this->assertSame(1, $result['summary']['exposed_sites']);
        $this->assertSame(1, $result['summary']['checked_plugins']);

        $report = $store->readReport();
        $this->assertIsArray($report);
        $this->assertSame(1, $report['sites_count']);
        $this->assertSame(1, $report['plugin_installs']);
        $this->assertCount(1, $report['exposures']);
        $this->assertSame(0, $report['issues']['lookup_errors']);

        $state = $store->readState();
        $this->assertSame(gmdate('Y-m-d\TH:i:s\Z', $now), $state['last_ok_at']);
        $this->assertNull($state['last_error']);
    }

    public function testPartialLookupFailuresStillWriteAReportWithIssueCounts(): void
    {
        $store = $this->makeStore();
        $mainWp = $this->mockMainWp([
            [
                'id' => '1',
                'name' => 'Alpha',
                'url' => 'https://alpha.test',
                'error' => null,
                'plugins' => [
                    'good-plugin' => ['version' => '1.0.0', 'active' => 1, 'name' => 'Good'],
                    'warn-plugin' => ['version' => '1.0.0', 'active' => 1, 'name' => 'Warn'],
                ],
            ],
        ]);
        $vulnerabilities = $this->mockVulnerabilities([
            'good-plugin' => ['vulns' => [], 'error' => null, 'degraded' => false],
            'warn-plugin' => ['vulns' => [], 'error' => 'warn-plugin: HTTP 503', 'degraded' => true],
        ]);

        $service = new SyncService($mainWp, $vulnerabilities, $store, new ReportBuilder());
        $result = $service->sync();

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['summary']['lookup_errors']);
        $this->assertSame(1, $result['summary']['degraded']);
        $report = $store->readReport();
        $this->assertSame(1, $report['issues']['lookup_errors']);
        $this->assertSame(['warn-plugin'], $report['issues']['degraded_slugs']);
        $this->assertNull($store->readState()['last_error']);
    }

    public function testAllLookupFailuresRetainTheLastGoodReport(): void
    {
        $store = $this->makeStore();
        $store->writeReport(['schema' => 1, 'sentinel' => 'keep-me']);
        $mainWp = $this->mockMainWp([
            [
                'id' => '1',
                'name' => 'Alpha',
                'url' => 'https://alpha.test',
                'error' => null,
                'plugins' => ['example-plugin' => ['version' => '1.0.0', 'active' => 1, 'name' => 'Example']],
            ],
        ]);
        $vulnerabilities = $this->mockVulnerabilities([
            'example-plugin' => [
                'vulns' => [],
                'error' => 'example-plugin: HTTP 503',
                'degraded' => false,
            ],
        ]);

        $service = new SyncService(
            $mainWp,
            $vulnerabilities,
            $store,
            new ReportBuilder(),
            static fn (): int => 1760000100
        );
        $result = $service->sync();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('no vulnerability responses', $result['error']);
        $this->assertSame('keep-me', $store->readReport()['sentinel'] ?? null);
        $this->assertStringContainsString('no vulnerability responses', $store->readState()['last_error']);
    }

    public function testInventoryFailureFallsBackToThePreviousInventory(): void
    {
        $store = $this->makeStore();
        $store->writeInventory([
            'fetched_at' => '2026-12-20T07:00:00Z',
            'sites' => [
                [
                    'id' => '1',
                    'name' => 'Alpha',
                    'url' => 'https://alpha.test',
                    'error' => null,
                    'plugins' => ['example-plugin' => ['version' => '1.0.0', 'active' => 1, 'name' => 'Example']],
                ],
            ],
        ]);

        $mainWp = $this->getMockBuilder(MainWpClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['fetchInventory'])
            ->getMock();
        $mainWp->method('fetchInventory')->willThrowException(new RuntimeException('MainWP API returned HTTP 502'));

        $vulnerabilities = $this->mockVulnerabilities([
            'example-plugin' => ['vulns' => [], 'error' => null, 'degraded' => false],
        ]);

        $service = new SyncService($mainWp, $vulnerabilities, $store, new ReportBuilder());
        $result = $service->sync();

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['summary']['inventory_refresh_failed']);
        $report = $store->readReport();
        $this->assertTrue($report['issues']['inventory_refresh_failed']);
        $this->assertSame('2026-12-20T07:00:00Z', $report['inventory_fetched_at']);
        $this->assertSame(1, $report['sites_count']);
    }

    public function testSyncRefusesToRunWhileLocked(): void
    {
        $store = $this->makeStore();
        $mainWp = $this->createMock(MainWpClient::class);
        $mainWp->expects($this->never())->method('fetchInventory');
        $vulnerabilities = $this->createMock(WpVulnerabilityClient::class);

        $this->assertTrue($store->acquireLock());
        $service = new SyncService($mainWp, $vulnerabilities, $store, new ReportBuilder());
        $result = $service->sync();
        $store->releaseLock();

        $this->assertFalse($result['ok']);
        $this->assertTrue($result['locked']);
    }

    private function mockMainWp(array $sites): MainWpClient
    {
        $mock = $this->getMockBuilder(MainWpClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['fetchInventory'])
            ->getMock();
        $mock->method('fetchInventory')->willReturn($sites);

        return $mock;
    }

    private function mockVulnerabilities(array $results): WpVulnerabilityClient
    {
        $mock = $this->getMockBuilder(WpVulnerabilityClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['fetch'])
            ->getMock();
        $mock->method('fetch')->willReturnCallback(
            static fn (string $slug): array => $results[$slug] ?? ['vulns' => [], 'error' => null, 'degraded' => false]
        );

        return $mock;
    }

    private function makeStore(): CacheStore
    {
        $directory = sys_get_temp_dir() . '/dopadash-wpcve-sync-' . bin2hex(random_bytes(6));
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
