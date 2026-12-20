<?php
/**
 * Unit Tests for ServerStatusWidget
 */

use PHPUnit\Framework\TestCase;

class ServerStatusWidgetTest extends TestCase {
    private $mockDb;
    private $widget;

    protected function setUp(): void {
        require_once __DIR__ . '/../../../src/Services/WidgetInterface.php';
        require_once __DIR__ . '/../../../src/Services/Widgets/ServerStatusWidget.php';

        $this->mockDb = $this->createMock(SecureDashboardDB::class);
        $GLOBALS['dashboardDB'] = $this->mockDb;

        $this->widget = new class extends \App\Services\Widgets\ServerStatusWidget {
            protected function checkSiteStatus(string $url): array {
                return [
                    'status' => 'Up',
                    'responseTime' => 42
                ];
            }
        };

        $_SESSION = [];
    }

    public function testGetDataAddsResponseTime(): void {
        $_SESSION['user_id'] = 1;

        $sites = [
            ['id' => '1', 'name' => 'Example', 'url' => 'example.com']
        ];

        $this->mockDb->expects($this->once())
            ->method('getWidgetData')
            ->with(1, 'widget-serverstatus', 'settings.json')
            ->willReturn(json_encode($sites));

        $result = $this->widget->getData();

        $this->assertArrayHasKey('sites', $result);
        $this->assertCount(1, $result['sites']);
        $this->assertEquals('Up', $result['sites'][0]['status']);
        $this->assertEquals(42, $result['sites'][0]['responseTime']);
    }

    public function testInvalidUrlReturnsUnknown(): void {
        $_SESSION['user_id'] = 1;

        $sites = [
            ['id' => '1', 'name' => 'Bad', 'url' => 'not a url']
        ];

        $this->mockDb->expects($this->once())
            ->method('getWidgetData')
            ->with(1, 'widget-serverstatus', 'settings.json')
            ->willReturn(json_encode($sites));

        $result = $this->widget->getData();

        $this->assertEquals('Unknown', $result['sites'][0]['status']);
        $this->assertNull($result['sites'][0]['responseTime']);
    }
}
