<?php
/**
 * Unit Tests for TimeTrackingWidget
 */

use PHPUnit\Framework\TestCase;
use App\Services\Widgets\TimeTrackingWidget;

class TimeTrackingWidgetTest extends TestCase {
    private $widget;
    private $mockDb;
    
    protected function setUp(): void {
        // Create mock database
        $this->mockDb = $this->createMock(SecureDashboardDB::class);
        
        // Mock global database
        global $dashboardDB;
        $dashboardDB = $this->mockDb;
        
        // Mock session
        $_SESSION['user_id'] = 1;
        
        $this->widget = new TimeTrackingWidget();
    }
    
    protected function tearDown(): void {
        unset($_SESSION['user_id']);
    }
    
    public function testGetNameReturnsCorrectWidgetName(): void {
        $this->assertEquals('widget-timetracking', $this->widget->getName());
    }
    
    public function testGetDataReturnsCorrectStructure(): void {
        // Arrange
        $this->mockDb->method('getWidgetData')
            ->willReturn(null);
        
        // Act
        $data = $this->widget->getData();
        
        // Assert
        $this->assertIsArray($data);
        $this->assertArrayHasKey('entries', $data);
        $this->assertArrayHasKey('total_today', $data);
        $this->assertArrayHasKey('widget_info', $data);
        $this->assertEquals(0, $data['total_today']);
        $this->assertIsArray($data['entries']);
    }
    
    public function testCalculatesTodaysTotalCorrectly(): void {
        // Arrange
        $today = date('Y-m-d');
        $todayEntries = json_encode([
            [
                'id' => 'test1',
                'description' => 'Task 1',
                'durationSeconds' => 3600, // 1 hour
                'created_at' => $today . 'T10:00:00.000Z'
            ],
            [
                'id' => 'test2',
                'description' => 'Task 2',
                'durationSeconds' => 7200, // 2 hours
                'created_at' => $today . 'T14:00:00.000Z'
            ]
        ]);
        
        $this->mockDb->method('getWidgetData')
            ->willReturnCallback(function($userId, $widgetName, $path) use ($today, $todayEntries) {
                $todayPath = str_replace('-', '/', $today) . '/entries.json';
                if ($path === $todayPath) {
                    return $todayEntries;
                }
                return null;
            });
        
        // Act
        $data = $this->widget->getData();
        
        // Assert
        $this->assertEquals(3, $data['total_today']); // 3 hours total
        $this->assertCount(2, $data['entries']); // Only today's entries returned
    }
    
    public function testHandlesEmptyEntries(): void {
        // Arrange
        $this->mockDb->method('getWidgetData')
            ->willReturn(null);
        
        // Act
        $data = $this->widget->getData();
        
        // Assert
        $this->assertEmpty($data['entries']);
        $this->assertEquals(0, $data['total_today']);
    }
    
    public function testSortsEntriesByDateDescending(): void {
        // Arrange
        $entries = json_encode([
            [
                'id' => 'old',
                'description' => 'Old task',
                'durationSeconds' => 3600,
                'created_at' => '2026-01-01T10:00:00.000Z'
            ],
            [
                'id' => 'new',
                'description' => 'New task',
                'durationSeconds' => 3600,
                'created_at' => '2026-01-04T10:00:00.000Z'
            ]
        ]);
        
        $this->mockDb->method('getWidgetData')
            ->willReturn($entries);
        
        // Act
        $data = $this->widget->getData();
        
        // Assert
        $this->assertNotEmpty($data['entries']);
        // First entry should be the newest
        $this->assertEquals('new', $data['entries'][0]['id']);
    }
    
    public function testReturnsEmptyDataWhenNotAuthenticated(): void {
        // Arrange
        unset($_SESSION['user_id']);
        
        // Act
        $data = $this->widget->getData();
        
        // Assert
        $this->assertEmpty($data['entries']);
        $this->assertEquals(0, $data['total_today']);
    }
    
    public function testWidgetInfoContainsRequiredFields(): void {
        // Arrange
        $this->mockDb->method('getWidgetData')
            ->willReturn(null);
        
        // Act
        $data = $this->widget->getData();
        
        // Assert
        $this->assertArrayHasKey('widget_info', $data);
        $this->assertArrayHasKey('name', $data['widget_info']);
        $this->assertArrayHasKey('description', $data['widget_info']);
        $this->assertArrayHasKey('icon', $data['widget_info']);
        $this->assertEquals('Time Tracking', $data['widget_info']['name']);
    }
}
