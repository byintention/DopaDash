<?php
/**
 * Unit Tests for ApiController
 * Note: Some methods call exit() so we test instantiation and structure only
 */

use PHPUnit\Framework\TestCase;

class ApiControllerTest extends TestCase {
    private $mockDb;
    private $mockAuthService;
    
    protected function setUp(): void {
        // Create mocks
        $this->mockDb = $this->createMock(SecureDashboardDB::class);
        $this->mockAuthService = $this->createMock(AuthService::class);
        
        // Clear session
        $_SESSION = [];
    }
    
    public function testControllerInstantiatesWithDependencies(): void {
        // Act
        $controller = new ApiController($this->mockDb, $this->mockAuthService);
        
        // Assert
        $this->assertInstanceOf(ApiController::class, $controller);
    }
    
    public function testControllerExtendsBaseController(): void {
        // Act
        $controller = new ApiController($this->mockDb, $this->mockAuthService);
        
        // Assert
        $this->assertInstanceOf(BaseController::class, $controller);
    }

    public function testSanitizeWidgetConfigsFiltersInvalidConfigs(): void {
        $controller = new ApiController($this->mockDb, $this->mockAuthService);
        
        $configs = [
            [
                'type' => 'widget-habits',
                'uid' => 'widget-habits-123',
                'position' => ['column' => 'left', 'index' => '0'],
                'settings' => ['foo' => 'bar']
            ],
            [
                'type' => 'widget-habits<script>',
                'uid' => 'bad uid',
                'position' => ['column' => 'middle', 'index' => -1]
            ]
        ];
        
        $method = new ReflectionMethod(ApiController::class, 'sanitizeWidgetConfigs');
        $method->setAccessible(true);
        
        $result = $method->invoke($controller, $configs);
        
        $this->assertCount(1, $result);
        $this->assertSame('widget-habits', $result[0]['type']);
        $this->assertSame('widget-habits-123', $result[0]['uid']);
        $this->assertSame('left', $result[0]['position']['column']);
        $this->assertSame(0, $result[0]['position']['index']);
        $this->assertSame(['foo' => 'bar'], $result[0]['settings']);
    }

    public function testSanitizeWidgetKeyRejectsInvalid(): void {
        $controller = new ApiController($this->mockDb, $this->mockAuthService);
        $method = new ReflectionMethod(ApiController::class, 'sanitizeWidgetKey');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($controller, 'widget-<bad>'));
        $this->assertSame('widget-valid', $method->invoke($controller, 'widget-valid'));
    }

    public function testSanitizeDataPathRejectsTraversal(): void {
        $controller = new ApiController($this->mockDb, $this->mockAuthService);
        $method = new ReflectionMethod(ApiController::class, 'sanitizeDataPath');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($controller, '../secrets.json'));
        $this->assertSame('2026/01/01/entries.json', $method->invoke($controller, '2026/01/01/entries.json'));
    }

    public function testConvertToCamelCaseMapsWordPressCve(): void {
        $controller = new ApiController($this->mockDb, $this->mockAuthService);
        $method = new ReflectionMethod(ApiController::class, 'convertToCamelCase');
        $method->setAccessible(true);

        $this->assertSame('WordPressCve', $method->invoke($controller, 'wordpresscve'));
    }
    
    protected function tearDown(): void {
        unset($_SESSION);
        unset($_GET);
    }
}
