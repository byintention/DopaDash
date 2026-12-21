<?php

use App\Services\Widgets\IcalWidget;
use PHPUnit\Framework\TestCase;

class IcalWidgetTest extends TestCase
{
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
    }

    public function testNormalizesCurrentSettingsShapeAndLegacyFeeds(): void
    {
        $widget = new IcalWidget();
        $method = new ReflectionMethod(IcalWidget::class, 'normalizeFeeds');
        $method->setAccessible(true);

        $current = $method->invoke($widget, [
            'feeds' => [
                ['url' => ' https://example.com/current.ics '],
                ['url' => 'https://example.com/current.ics'],
            ],
        ]);
        $this->assertSame([['url' => 'https://example.com/current.ics']], $current);

        $legacy = $method->invoke($widget, [
            ['url' => 'https://example.com/legacy.ics'],
        ]);
        $this->assertSame([['url' => 'https://example.com/legacy.ics']], $legacy);

        $nested = $method->invoke($widget, [
            'feeds' => [
                [['url' => 'https://example.com/old-a.ics']],
                ['feeds' => [['url' => 'https://example.com/old-b.ics']]],
                ['url' => ''],
                ['not-a-feed' => true],
            ],
        ]);
        $this->assertSame([
            ['url' => 'https://example.com/old-a.ics'],
            ['url' => 'https://example.com/old-b.ics'],
        ], $nested);
    }

    public function testGetDataReturnsNormalizedSavedFeeds(): void
    {
        $this->mockDb->method('getWidgetData')->willReturn(json_encode([
            'feeds' => [['url' => 'https://example.com/feed.ics']],
        ]));

        // Avoid an outbound request by asserting the feed list through a closure
        // that replaces the ICal fetch behaviour in a subclass.
        $widget = new class extends IcalWidget {
            protected function fetchTodayEvents(string $url): array
            {
                return [];
            }
        };

        $data = $widget->getData();

        $this->assertSame([['url' => 'https://example.com/feed.ics']], $data['feeds']);
        $this->assertSame([], $data['events']);
    }
}
