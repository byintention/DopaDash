<?php

use App\Services\Widgets\WordPressCveWidget;
use App\Services\WordPressCve\CacheStore;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class WordPressCveWidgetTest extends TestCase
{
    private array $tempDirs = [];
    private $mockDb;

    protected function setUp(): void
    {
        $this->mockDb = $this->createMock(SecureDashboardDB::class);
        $GLOBALS['dashboardDB'] = $this->mockDb;
        $_SESSION = ['user_id' => 1];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        foreach ($this->tempDirs as $directory) {
            $this->removeDirectory($directory);
        }
        $this->tempDirs = [];
    }

    public function testNameAndDisplayName(): void
    {
        [$widget] = $this->makeWidget();

        $this->assertSame('widget-wordpresscve', $widget->getName());
        $this->assertSame('WordPress CVE', $widget->getDisplayName());
    }

    public function testFiltersByThresholdAndBuildsWarningsAndSummary(): void
    {
        [$widget, $store] = $this->makeWidget();
        $store->writeReport($this->report());
        $this->mockDb->method('getWidgetData')->willReturn(json_encode([
            'threshold' => 8.0,
            'include_inactive' => true,
        ]));

        $data = $widget->getData();

        $this->assertTrue($data['configured']);
        $this->assertCount(2, $data['exposures']);
        $this->assertSame('critical', $data['exposures'][0]['uuid']);
        $this->assertSame(2, $data['summary']['pairs']);
        $this->assertSame(1, $data['summary']['critical']);
        $this->assertSame(2, $data['summary']['exposed_sites']);
        $this->assertSame(2, $data['summary']['total_sites']);
        $this->assertSame(3, $data['summary']['plugin_installs']);
        $this->assertCount(4, $data['warnings']);
        $this->assertStringContainsString('Inventory refresh failed', $data['warnings'][0]);
    }

    public function testCanExcludeInactiveInstallations(): void
    {
        [$widget, $store] = $this->makeWidget();
        $store->writeReport($this->report());
        $this->mockDb->method('getWidgetData')->willReturn(json_encode([
            'threshold' => 8.0,
            'include_inactive' => false,
        ]));

        $data = $widget->getData();

        $this->assertCount(2, $data['exposures']);
        $this->assertSame(2, $data['summary']['pairs']);
        $this->assertSame(1, $data['summary']['exposed_sites']);
        $this->assertCount(1, $data['exposures'][0]['hits']);
        $this->assertTrue($data['exposures'][0]['hits'][0]['active']);
    }

    public function testFallsBackToDefaultThresholdWhenStoredValueIsInvalid(): void
    {
        [$widget, $store] = $this->makeWidget();
        $store->writeReport($this->report());
        $this->mockDb->method('getWidgetData')->willReturn(json_encode([
            'threshold' => 'not-a-number',
            'include_inactive' => true,
        ]));

        $data = $widget->getData();

        $this->assertSame(8.0, $data['settings']['threshold']);
    }

    public function testReturnsNotConfiguredWithoutMainWpCredentials(): void
    {
        [$widget, $store] = $this->makeWidget(['mainwp_url' => '', 'mainwp_api_key' => '']);
        $store->writeReport($this->report());
        $this->mockDb->method('getWidgetData')->willReturn(null);

        $data = $widget->getData();

        $this->assertFalse($data['configured']);
        $this->assertNull($data['generated_at']);
        $this->assertSame([], $data['exposures']);
    }

    public function testReturnsLastErrorWhenNoReportExists(): void
    {
        [$widget, $store] = $this->makeWidget();
        $store->writeState(['last_error' => 'no vulnerability responses: API down']);
        $this->mockDb->method('getWidgetData')->willReturn(null);

        $data = $widget->getData();

        $this->assertTrue($data['configured']);
        $this->assertNull($data['generated_at']);
        $this->assertSame('no vulnerability responses: API down', $data['last_error']);
    }

    private function makeWidget(array $config = []): array
    {
        $directory = sys_get_temp_dir() . '/dopadash-wpcve-widget-' . bin2hex(random_bytes(6));
        $this->tempDirs[] = $directory;
        $store = new CacheStore($directory);
        $config = array_merge([
            'mainwp_url' => 'https://mainwp.test',
            'mainwp_api_key' => 'test-key',
            'cache_dir' => $directory,
        ], $config);

        return [new WordPressCveWidget($store, $config), $store];
    }

    private function report(): array
    {
        return [
            'schema' => 1,
            'generated_at' => '2026-12-21T07:00:00Z',
            'inventory_fetched_at' => '2026-12-20T07:00:00Z',
            'sites_count' => 2,
            'plugin_installs' => 3,
            'exposures' => [
                [
                    'slug' => 'example-plugin',
                    'uuid' => 'critical',
                    'title' => 'Example Plugin - RCE',
                    'score' => 9.8,
                    'severity' => 'Critical',
                    'cve' => 'CVE-2026-1000',
                    'date' => '2026-12-01',
                    'fix' => 'update to 2.0.0 or newer',
                    'hits' => [
                        ['site_id' => '1', 'name' => 'Alpha', 'url' => 'https://alpha.test', 'version' => '1.0.0', 'active' => true],
                        ['site_id' => '2', 'name' => 'Beta', 'url' => 'https://beta.test', 'version' => '1.0.0', 'active' => false],
                    ],
                ],
                [
                    'slug' => 'high-plugin',
                    'uuid' => 'high',
                    'title' => 'High Plugin - XSS',
                    'score' => 8.2,
                    'severity' => 'High',
                    'cve' => null,
                    'date' => '',
                    'fix' => 'update to 1.4.0 or newer',
                    'hits' => [
                        ['site_id' => '1', 'name' => 'Alpha', 'url' => 'https://alpha.test', 'version' => '1.3.0', 'active' => true],
                    ],
                ],
                [
                    'slug' => 'medium-plugin',
                    'uuid' => 'medium',
                    'title' => 'Medium Plugin - XSS',
                    'score' => 6.1,
                    'severity' => 'Medium',
                    'cve' => null,
                    'date' => '',
                    'fix' => 'update to 3.0.0 or newer',
                    'hits' => [
                        ['site_id' => '1', 'name' => 'Alpha', 'url' => 'https://alpha.test', 'version' => '2.0.0', 'active' => true],
                    ],
                ],
            ],
            'issues' => [
                'unreadable_sites' => 1,
                'lookup_errors' => 2,
                'degraded_slugs' => ['example-plugin'],
                'inventory_refresh_failed' => true,
            ],
        ];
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
