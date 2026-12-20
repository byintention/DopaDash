<?php

use PHPUnit\Framework\TestCase;

class DatabaseAuthTest extends TestCase {
    private SecureDashboardDB $db;

    protected function setUp(): void {
        $this->db = new SecureDashboardDB(':memory:');
    }

    public function testDefaultAdminUsesModernHashAndMustChangePassword(): void {
        $admin = $this->db->getUserById(1);
        $this->assertIsArray($admin);
        $this->assertSame('admin', $admin['username']);
        $this->assertSame(1, (int) $admin['must_change_password']);

        $result = $this->db->db->query('SELECT password_hash, salt FROM users WHERE id = 1');
        $row = $result->fetchArray(SQLITE3_ASSOC);

        $this->assertTrue($this->db->isModernPasswordHash($row['password_hash']));
        $this->assertTrue(password_verify(SecureDashboardDB::BOOTSTRAP_ADMIN_PASSWORD, $row['password_hash']));
        $this->assertSame('', $row['salt']);
    }

    public function testVerifyUserAcceptsBootstrapPassword(): void {
        $user = $this->db->verifyUser('admin', SecureDashboardDB::BOOTSTRAP_ADMIN_PASSWORD);
        $this->assertIsArray($user);
        $this->assertSame('admin', $user['username']);
        $this->assertArrayNotHasKey('password_hash', $user);
        $this->assertSame(1, $user['must_change_password']);
    }

    public function testVerifyUserRejectsWrongPassword(): void {
        $this->assertNull($this->db->verifyUser('admin', 'wrong-password'));
    }

    public function testLegacySha256HashIsUpgradedOnSuccessfulLogin(): void {
        $salt = bin2hex(random_bytes(16));
        $legacyHash = hash('sha256', 'legacy-secret' . $salt);

        $stmt = $this->db->db->prepare('
            INSERT INTO users (username, email, password_hash, salt, role, must_change_password)
            VALUES (:username, :email, :password_hash, :salt, :role, 0)
        ');
        $stmt->bindValue(':username', 'legacy', SQLITE3_TEXT);
        $stmt->bindValue(':email', 'legacy@localhost', SQLITE3_TEXT);
        $stmt->bindValue(':password_hash', $legacyHash, SQLITE3_TEXT);
        $stmt->bindValue(':salt', $salt, SQLITE3_TEXT);
        $stmt->bindValue(':role', 'user', SQLITE3_TEXT);
        $stmt->execute();

        $user = $this->db->verifyUser('legacy', 'legacy-secret');
        $this->assertIsArray($user);

        $result = $this->db->db->query("SELECT password_hash, salt FROM users WHERE username = 'legacy'");
        $row = $result->fetchArray(SQLITE3_ASSOC);

        $this->assertTrue($this->db->isModernPasswordHash($row['password_hash']));
        $this->assertTrue(password_verify('legacy-secret', $row['password_hash']));
        $this->assertSame('', $row['salt']);
    }

    public function testUpdatePasswordClearsMustChangeFlag(): void {
        $this->assertTrue($this->db->updatePassword(1, 'a-stronger-password', true));

        $admin = $this->db->getUserById(1);
        $this->assertSame(0, (int) $admin['must_change_password']);
        $this->assertIsArray($this->db->verifyUser('admin', 'a-stronger-password'));
        $this->assertNull($this->db->verifyUser('admin', SecureDashboardDB::BOOTSTRAP_ADMIN_PASSWORD));
    }

    public function testExistingDatabaseFlagsBootstrapAdminOnMigrate(): void {
        $path = sys_get_temp_dir() . '/dopadash-auth-' . uniqid('', true) . '.db';
        $sqlite = new SQLite3($path);
        $sqlite->exec('
            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                salt TEXT NOT NULL,
                role TEXT DEFAULT "user",
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_login DATETIME,
                login_attempts INTEGER DEFAULT 0,
                locked_until DATETIME
            )
        ');
        $salt = bin2hex(random_bytes(16));
        $hash = hash('sha256', SecureDashboardDB::BOOTSTRAP_ADMIN_PASSWORD . $salt);
        $stmt = $sqlite->prepare('
            INSERT INTO users (username, email, password_hash, salt, role)
            VALUES (:username, :email, :password_hash, :salt, :role)
        ');
        $stmt->bindValue(':username', 'admin', SQLITE3_TEXT);
        $stmt->bindValue(':email', 'admin@localhost', SQLITE3_TEXT);
        $stmt->bindValue(':password_hash', $hash, SQLITE3_TEXT);
        $stmt->bindValue(':salt', $salt, SQLITE3_TEXT);
        $stmt->bindValue(':role', 'admin', SQLITE3_TEXT);
        $stmt->execute();
        $sqlite->close();

        try {
            $migrated = new SecureDashboardDB($path);
            $admin = $migrated->getUserById(1);
            $this->assertSame(1, (int) $admin['must_change_password']);
        } finally {
            @unlink($path);
            @unlink($path . '-wal');
            @unlink($path . '-shm');
        }
    }
}
