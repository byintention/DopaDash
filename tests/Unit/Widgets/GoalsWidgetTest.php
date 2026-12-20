<?php
/**
 * Unit Tests for GoalsWidget
 */

use PHPUnit\Framework\TestCase;

class GoalsWidgetTest extends TestCase {
    private $widget;
    private $mockDb;
    
    protected function setUp(): void {
        // Load widget interface and class
        require_once __DIR__ . '/../../../src/Services/WidgetInterface.php';
        require_once __DIR__ . '/../../../src/Services/Widgets/GoalsWidget.php';
        
        $this->mockDb = $this->createMock(SecureDashboardDB::class);
        $GLOBALS['dashboardDB'] = $this->mockDb;
        $this->widget = new \App\Services\Widgets\GoalsWidget();
        
        // Clear session
        $_SESSION = [];
    }
    
    public function testGetNameReturnsCorrectName(): void {
        // Act
        $name = $this->widget->getName();
        
        // Assert
        $this->assertEquals('widget-goals', $name);
    }
    
    public function testGetDataReturnsGoalsForAuthenticatedUser(): void {
        // Arrange
        $_SESSION['user_id'] = 1;
        
        $mockGoals = [
            ['id' => '1', 'name' => 'Test Goal', 'scale' => 'daily', 'url' => ''],
            ['id' => '2', 'name' => 'Another Goal', 'scale' => 'weekly', 'url' => 'https://example.com']
        ];
        
        $this->mockDb->expects($this->once())
            ->method('getWidgetData')
            ->with(1, 'widget-goals', 'settings.json')
            ->willReturn(json_encode($mockGoals));
        
        // Act
        $result = $this->widget->getData();
        
        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('goals', $result);
        $this->assertArrayHasKey('widget_info', $result);
        $this->assertCount(2, $result['goals']);
        $this->assertEquals('Test Goal', $result['goals'][0]['name']);
        $this->assertEquals('Goals', $result['widget_info']['name']);
        $this->assertStringContainsString('<svg', $result['widget_info']['icon']);
    }
    
    public function testGetDataReturnsEmptyArrayWithoutSession(): void {
        // Arrange - no session
        
        // Act
        $result = $this->widget->getData();
        
        // Assert
        $this->assertArrayHasKey('goals', $result);
        $this->assertEmpty($result['goals']);
    }
    
    public function testGetDataHandlesInvalidJson(): void {
        // Arrange
        $_SESSION['user_id'] = 1;
        
        $this->mockDb->expects($this->once())
            ->method('getWidgetData')
            ->willReturn('invalid json');
        
        // Act
        $result = $this->widget->getData();
        
        // Assert
        $this->assertArrayHasKey('goals', $result);
        $this->assertEmpty($result['goals']);
    }
    
    public function testGetDataHandlesNullData(): void {
        // Arrange
        $_SESSION['user_id'] = 1;
        
        $this->mockDb->expects($this->exactly(2))
            ->method('getWidgetData')
            ->willReturn(null);
        
        // Act
        $result = $this->widget->getData();
        
        // Assert
        $this->assertArrayHasKey('goals', $result);
        $this->assertEmpty($result['goals']);
    }

    public function testGetDataFallsBackToLegacyGoalsKey(): void {
        $_SESSION['user_id'] = 1;

        $legacyGoals = [
            ['id' => '1', 'name' => 'Legacy Goal', 'scale' => 'daily', 'url' => '']
        ];

        $calls = [];
        $this->mockDb->expects($this->exactly(2))
            ->method('getWidgetData')
            ->willReturnCallback(function (...$args) use (&$calls, $legacyGoals) {
                $calls[] = $args;
                if (count($calls) === 1) {
                    return null;
                }
                return json_encode($legacyGoals);
            });

        $result = $this->widget->getData();

        $this->assertEquals([1, 'widget-goals', 'settings.json'], $calls[0]);
        $this->assertEquals([1, 'goals', 'settings.json'], $calls[1]);
        $this->assertCount(1, $result['goals']);
        $this->assertEquals('Legacy Goal', $result['goals'][0]['name']);
    }
}
