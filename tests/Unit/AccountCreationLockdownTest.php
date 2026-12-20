<?php
/**
 * Ensures public account creation stays disabled and manual CLI creation works.
 */

use PHPUnit\Framework\TestCase;

class AccountCreationLockdownTest extends TestCase {
    public function testCreateUserRoutesAreNotRegistered(): void {
        $source = file_get_contents(dirname(__DIR__, 2) . '/public/index.php');

        $this->assertStringNotContainsString('/api/createUser', $source);
        $this->assertStringNotContainsString('/createUser', $source);
    }

    public function testAuthLayerHasNoPublicCreateUserAction(): void {
        $this->assertFalse(method_exists(AuthController::class, 'createUser'));
        $this->assertFalse(method_exists(AuthService::class, 'createUser'));
    }

    public function testCliScriptCreatesUser(): void {
        $path = sys_get_temp_dir() . '/dopadash-cli-user-' . uniqid('', true) . '.db';

        try {
            [$exitCode, $stdout, $stderr] = $this->runCliScript($path, [
                'manualuser',
                'manual@example.com',
                'a-strong-password',
            ]);

            $this->assertSame(0, $exitCode, "CLI failed: $stderr");
            $this->assertStringContainsString('Created user', $stdout);

            $db = new SecureDashboardDB($path);
            $user = $db->verifyUser('manualuser', 'a-strong-password');
            $this->assertIsArray($user);
            $this->assertSame('manualuser', $user['username']);
        } finally {
            @unlink($path);
            @unlink($path . '-wal');
            @unlink($path . '-shm');
        }
    }

    public function testCliScriptRejectsShortPassword(): void {
        $path = sys_get_temp_dir() . '/dopadash-cli-short-' . uniqid('', true) . '.db';

        try {
            [$exitCode, $stdout, $stderr] = $this->runCliScript($path, [
                'shortuser',
                'short@example.com',
                'short',
            ]);

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('at least', $stderr);
            $this->assertStringNotContainsString('Created user', $stdout);
        } finally {
            @unlink($path);
            @unlink($path . '-wal');
            @unlink($path . '-shm');
        }
    }

    /**
     * @return array{0: int, 1: string, 2: string}
     */
    private function runCliScript(string $dbPath, array $args): array {
        $script = dirname(__DIR__, 2) . '/bin/create-user.php';
        $command = array_merge([PHP_BINARY, $script], $args);
        $escaped = implode(' ', array_map('escapeshellarg', $command));

        $env = $_ENV;
        $env['DASHBOARD_DB_PATH'] = $dbPath;
        // Ensure PATH and PHP_BINARY's directory are available in child.
        $env['PATH'] = getenv('PATH') ?: '';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($escaped, $descriptors, $pipes, dirname(__DIR__, 2), $env);
        $this->assertIsResource($process, 'Failed to start CLI script');

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return [$exitCode, (string) $stdout, (string) $stderr];
    }
}
