<?php
/**
 * Guards the PHPUnit harness so unit tests cannot open production SQLite
 * or inherit a live PHP session from bootstrap.
 */

use PHPUnit\Framework\TestCase;

class BootstrapTest extends TestCase {
    public function testAppEnvIsTesting(): void {
        $this->assertTrue(defined('APP_ENV'));
        $this->assertSame('testing', APP_ENV);
    }

    public function testBootstrapDoesNotStartAPhpSession(): void {
        $this->assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testInMemoryDatabaseDoesNotTouchProductionFile(): void {
        $productionPath = dirname(__DIR__, 2) . '/secure/dashboard.db';
        $mtimeBefore = is_file($productionPath) ? filemtime($productionPath) : null;

        $db = new SecureDashboardDB(':memory:');
        $admin = $db->getUserById(1);

        $this->assertIsArray($admin);
        $this->assertSame('admin', $admin['username']);

        if ($mtimeBefore !== null) {
            $this->assertSame($mtimeBefore, filemtime($productionPath));
        } else {
            $this->assertFileDoesNotExist($productionPath);
        }
    }
}
