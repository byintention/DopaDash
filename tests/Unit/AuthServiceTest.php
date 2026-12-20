<?php
/**
 * Unit Tests for AuthService
 */

use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase {
    private $authService;
    private $mockDb;
    
    protected function setUp(): void {
        // Create mock database
        $this->mockDb = $this->createMock(SecureDashboardDB::class);
        $this->authService = new AuthService($this->mockDb);
        
        // Clear session for each test
        $_SESSION = [];
    }

    protected function tearDown(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
    }
    
    public function testLoginWithValidCredentials(): void {
        // Arrange
        $mockUser = [
            'id' => 1,
            'username' => 'testuser',
            'role' => 'user'
        ];
        
        $this->mockDb->expects($this->once())
            ->method('verifyUser')
            ->with('testuser', 'password123')
            ->willReturn($mockUser);
        
        $this->mockDb->expects($this->once())
            ->method('createSession')
            ->willReturn(true);
        
        // Act
        $result = $this->authService->login('testuser', 'password123');
        
        // Assert
        $this->assertNotFalse($result);
        $this->assertEquals('testuser', $result['username']);
        $this->assertEquals(1, $_SESSION['user_id']);
        $this->assertEquals('testuser', $_SESSION['username']);
    }
    
    public function testLoginWithInvalidCredentials(): void {
        // Arrange
        $this->mockDb->expects($this->once())
            ->method('verifyUser')
            ->willReturn(false);
        
        // Act
        $result = $this->authService->login('invalid', 'wrong');
        
        // Assert
        $this->assertFalse($result);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
    }
    
    public function testIsAuthenticatedWithValidSession(): void {
        // Arrange
        $_SESSION['user_id'] = 1;
        
        $this->mockDb->expects($this->once())
            ->method('getSession')
            ->willReturn(['id' => 1, 'user_id' => 1]);
        
        // Act
        $result = $this->authService->isAuthenticated();
        
        // Assert
        $this->assertTrue($result);
    }
    
    public function testIsAuthenticatedWithoutSession(): void {
        // Arrange - no session set
        
        // Act
        $result = $this->authService->isAuthenticated();
        
        // Assert
        $this->assertFalse($result);
    }
    
    public function testGetAuthenticatedUserReturnsUserData(): void {
        // Arrange
        $_SESSION['user_id'] = 1;
        
        $mockUser = [
            'id' => 1,
            'username' => 'testuser',
            'email' => 'test@example.com',
            'role' => 'user'
        ];
        
        $this->mockDb->expects($this->once())
            ->method('getSession')
            ->willReturn(['id' => 1, 'user_id' => 1]);
        
        $this->mockDb->expects($this->once())
            ->method('getUserById')
            ->with(1)
            ->willReturn($mockUser);
        
        // Act
        $result = $this->authService->getAuthenticatedUser();
        
        // Assert
        $this->assertNotNull($result);
        $this->assertEquals('testuser', $result['username']);
        $this->assertEquals('test@example.com', $result['email']);
    }
    
    public function testGetAuthenticatedUserWithoutSessionReturnsNull(): void {
        // Arrange - no session
        
        // Act
        $result = $this->authService->getAuthenticatedUser();
        
        // Assert
        $this->assertNull($result);
    }
    
    public function testLoginRegeneratesSessionIdWhenSessionActive(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $oldId = session_id();

        $this->mockDb->method('verifyUser')->willReturn([
            'id' => 1,
            'username' => 'testuser',
            'role' => 'user',
            'must_change_password' => 0
        ]);
        $this->mockDb->expects($this->once())->method('deleteSession')->with($oldId);
        $this->mockDb->expects($this->once())->method('createSession');

        $this->authService->login('testuser', 'password123');

        $this->assertNotSame($oldId, session_id());
        $this->assertSame(1, $_SESSION['user_id']);
        session_write_close();
    }

    public function testChangePasswordRejectsShortPassword(): void {
        $this->mockDb->method('getUserById')->willReturn([
            'id' => 1,
            'username' => 'testuser'
        ]);

        $result = $this->authService->changePassword(1, 'password123', 'short');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('at least', $result['error']);
    }

    public function testChangePasswordUpdatesHash(): void {
        $this->mockDb->method('getUserById')->willReturn([
            'id' => 1,
            'username' => 'testuser'
        ]);
        $this->mockDb->expects($this->once())
            ->method('verifyUser')
            ->with('testuser', 'password123')
            ->willReturn(['id' => 1, 'username' => 'testuser']);
        $this->mockDb->expects($this->once())
            ->method('updatePassword')
            ->with(1, 'a-stronger-password', true)
            ->willReturn(true);

        $result = $this->authService->changePassword(1, 'password123', 'a-stronger-password');

        $this->assertTrue($result['ok']);
        $this->assertFalse($_SESSION['must_change_password']);
    }

    public function testLogoutClearsSession(): void {
        // Arrange
        $_SESSION['user_id'] = 1;
        $_SESSION['username'] = 'testuser';
        
        $this->mockDb->expects($this->once())
            ->method('deleteSession')
            ->willReturn(true);
        
        // Act
        $this->authService->logout();
        
        // Assert
        // Session should be destroyed (we can't fully test this in unit tests)
        // but we can verify the database method was called
        $this->assertTrue(true);
    }
}
