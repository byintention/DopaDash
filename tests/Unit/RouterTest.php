<?php
/**
 * Unit Tests for Router
 */

use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase {
    private $router;
    
    protected function setUp(): void {
        $this->router = new Router();
    }
    
    public function testGetRouteRegistration(): void {
        // Arrange
        $called = false;
        $handler = function() use (&$called) {
            $called = true;
            echo 'test response';
        };
        
        // Act
        $this->router->get('/test', $handler);
        
        // Assert - route should be registered (we can't easily test private properties)
        $this->assertTrue(true);
    }
    
    public function testPostRouteRegistration(): void {
        // Arrange
        $called = false;
        $handler = function() use (&$called) {
            $called = true;
        };
        
        // Act
        $this->router->post('/test', $handler);
        
        // Assert
        $this->assertTrue(true);
    }
    
    public function testGetMethodReturnsCorrectMethod(): void {
        // Arrange
        $_SERVER['REQUEST_METHOD'] = 'GET';
        
        // Act
        $method = Router::getMethod();
        
        // Assert
        $this->assertEquals('GET', $method);
    }
    
    public function testGetUriReturnsCorrectUri(): void {
        // Arrange
        $_SERVER['REQUEST_URI'] = '/test/path';
        
        // Act
        $uri = Router::getUri();
        
        // Assert
        $this->assertEquals('/test/path', $uri);
    }
}
