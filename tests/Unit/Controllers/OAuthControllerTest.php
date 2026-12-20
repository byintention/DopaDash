<?php
/**
 * Unit Tests for OAuthController
 * Note: Methods redirect/exit so we test instantiation only
 */

use PHPUnit\Framework\TestCase;
use App\Controllers\OAuthController;

class OAuthControllerTest extends TestCase {
    protected function setUp(): void {
        // Mock global config and database
        global $appConfig, $dashboardDB;
        
        $appConfig = [
            'oauth' => [
                'basecamp' => [
                    'client_id' => 'test_client_id',
                    'client_secret' => 'test_client_secret',
                    'redirect_uri' => 'http://localhost/oauth/basecamp/callback'
                ]
            ]
        ];
        
        $dashboardDB = $this->createMock(SecureDashboardDB::class);
        
        // Clear session
        $_SESSION = [];
    }
    
    public function testControllerInstantiatesWithGlobalDependencies(): void {
        // Act
        $controller = new OAuthController();
        
        // Assert
        $this->assertInstanceOf(OAuthController::class, $controller);
    }
    
    public function testControllerExtendsBaseController(): void {
        // Act
        $controller = new OAuthController();
        
        // Assert
        $this->assertInstanceOf(\BaseController::class, $controller);
    }
    
    protected function tearDown(): void {
        unset($_SESSION);
        unset($_GET);
        unset($GLOBALS['appConfig']);
        unset($GLOBALS['dashboardDB']);
    }
}
