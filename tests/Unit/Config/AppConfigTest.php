<?php
/**
 * Unit Tests for app configuration env loading
 */

use PHPUnit\Framework\TestCase;

class AppConfigTest extends TestCase {
    private array $envBackup = [];

    protected function setUp(): void {
        $this->envBackup = $_ENV;
    }

    protected function tearDown(): void {
        $_ENV = $this->envBackup;
    }

    public function testConfigReadsValuesFromEnvArray(): void {
        $_ENV['APP_URL'] = 'http://localhost:9000';
        $_ENV['APP_SECRET_KEY'] = 'test-secret';
        $_ENV['APP_TIMEZONE'] = 'Europe/London';
        $_ENV['BASECAMP_CLIENT_ID'] = 'client-id';
        $_ENV['BASECAMP_CLIENT_SECRET'] = 'client-secret';
        $_ENV['BASECAMP_REDIRECT_URI'] = 'http://localhost:9000/oauth/basecamp/callback';
        $_ENV['SESSION_LIFETIME'] = '3600';
        $_ENV['APP_DEBUG'] = 'false';
        $_ENV['MAINWP_URL'] = 'https://mainwp.example.com';
        $_ENV['MAINWP_API_KEY'] = 'mainwp-test-key';

        $config = require __DIR__ . '/../../../config/app.php';

        $this->assertSame('http://localhost:9000', $config['base_url']);
        $this->assertSame('test-secret', $config['secret_key']);
        $this->assertSame('Europe/London', $config['timezone']);
        $this->assertSame(3600, $config['session_lifetime']);
        $this->assertFalse($config['debug']);
        $this->assertSame('client-id', $config['oauth']['basecamp']['client_id']);
        $this->assertSame('client-secret', $config['oauth']['basecamp']['client_secret']);
        $this->assertSame('http://localhost:9000/oauth/basecamp/callback', $config['oauth']['basecamp']['redirect_uri']);
        $this->assertSame('https://mainwp.example.com', $config['wordpress_cve']['mainwp_url']);
        $this->assertSame('mainwp-test-key', $config['wordpress_cve']['mainwp_api_key']);
    }

    public function testDebugTrueWhenAppDebugIsTrue(): void {
        $_ENV['APP_DEBUG'] = 'true';

        $config = require __DIR__ . '/../../../config/app.php';

        $this->assertTrue($config['debug']);
    }
}
