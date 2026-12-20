<?php
/**
 * Enhanced Database setup and management for Dashboard
 * Phase 1: Security Overhaul
 */

class SecureDashboardDB {
    public const BOOTSTRAP_ADMIN_PASSWORD = 'admin123';
    public const MIN_PASSWORD_LENGTH = 10;

    public $db;
    private $dbPath;
    
    public function __construct($dbPath = null) {
        // Default to secure directory if no path provided
        $this->dbPath = $dbPath ?: __DIR__ . '/dashboard.db';
        
        try {
            $this->db = new SQLite3($this->dbPath);
            // Increase busy timeout to handle concurrent requests better
            $this->db->busyTimeout(10000); // 10 seconds
            // Enable WAL mode for better concurrent read performance
            $this->db->exec('PRAGMA journal_mode = WAL');
            $this->db->exec('PRAGMA foreign_keys = ON');
            $this->createTables();
            $this->migrateSchema();
            $this->createDefaultAdmin();
        } catch (Exception $e) {
            error_log("Database creation failed: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function createTables() {
        // Users table (enhanced with security features)
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                salt TEXT NOT NULL,
                role TEXT DEFAULT "user",
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_login DATETIME,
                login_attempts INTEGER DEFAULT 0,
                locked_until DATETIME,
                must_change_password INTEGER NOT NULL DEFAULT 0
            )
        ');
        
        // App settings table
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS app_settings (
                user_id INTEGER,
                setting_key TEXT NOT NULL,
                setting_value TEXT,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                PRIMARY KEY (user_id, setting_key)
            )
        ');
        
        // Widget configurations table
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS widget_configs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                widget_type TEXT NOT NULL,
                widget_uid TEXT NOT NULL,
                position_column TEXT NOT NULL CHECK (position_column IN ("left", "right")),
                position_index INTEGER NOT NULL,
                settings TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE(user_id, widget_uid)
            )
        ');
        
        // Widget data table
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS widget_data (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                widget_type TEXT NOT NULL,
                data_key TEXT NOT NULL,
                data_value TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE(user_id, widget_type, data_key)
            )
        ');
        
        // Session management table
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS sessions (
                session_id TEXT PRIMARY KEY,
                user_id INTEGER,
                ip_address TEXT,
                user_agent TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ');
        
        // Widget cache table for fast loading
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS widget_cache (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                widget_name TEXT NOT NULL,
                content TEXT NOT NULL,
                last_updated DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE(user_id, widget_name)
            )
        ');
        
        // Create index for faster lookups
        $this->db->exec('
            CREATE INDEX IF NOT EXISTS idx_widget_cache_user_widget 
            ON widget_cache(user_id, widget_name)
        ');
        
        // OAuth tokens table
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS oauth_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                provider TEXT NOT NULL,
                access_token TEXT NOT NULL,
                refresh_token TEXT,
                expires_at DATETIME,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE(user_id, provider)
            )
        ');
        
        // Create indexes for performance
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_users_username ON users(username)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_users_email ON users(email)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_widget_configs_user ON widget_configs(user_id)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_widget_data_user ON widget_data(user_id)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_sessions_user ON sessions(user_id)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_sessions_expires ON sessions(expires_at)');
        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_oauth_tokens_user ON oauth_tokens(user_id, provider)');
    }

    private function migrateSchema(): void {
        if (!$this->usersHasColumn('must_change_password')) {
            $this->db->exec('ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0');
            $this->flagBootstrapAdminIfNeeded();
        }
    }

    private function usersHasColumn(string $name): bool {
        $result = $this->db->query('PRAGMA table_info(users)');
        if ($result === false) {
            return false;
        }
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            if (($row['name'] ?? '') === $name) {
                return true;
            }
        }
        return false;
    }

    private function flagBootstrapAdminIfNeeded(): void {
        $stmt = $this->db->prepare('SELECT id, password_hash, salt FROM users WHERE username = :username');
        $stmt->bindValue(':username', 'admin', SQLITE3_TEXT);
        $result = $stmt->execute();
        $admin = $result->fetchArray(SQLITE3_ASSOC);
        if (!$admin) {
            return;
        }

        if ($this->passwordMatches($admin['password_hash'], $admin['salt'] ?? '', self::BOOTSTRAP_ADMIN_PASSWORD)) {
            $update = $this->db->prepare('UPDATE users SET must_change_password = 1 WHERE id = :id');
            $update->bindValue(':id', $admin['id'], SQLITE3_INTEGER);
            $update->execute();
        }
    }

    private function passwordAlgo(): string|int {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    public function hashPassword(string $password): string {
        return password_hash($password, $this->passwordAlgo());
    }

    public function isModernPasswordHash(string $hash): bool {
        return str_starts_with($hash, '$argon2')
            || str_starts_with($hash, '$2y$')
            || str_starts_with($hash, '$2a$')
            || str_starts_with($hash, '$2b$');
    }

    public function passwordMatches(string $hash, string $salt, string $password): bool {
        if ($this->isModernPasswordHash($hash)) {
            return password_verify($password, $hash);
        }

        return hash_equals($hash, hash('sha256', $password . $salt));
    }
    
    private function createDefaultAdmin() {
        // Check if admin user exists
        $stmt = $this->db->prepare('SELECT id FROM users WHERE username = :username');
        $stmt->bindValue(':username', 'admin', SQLITE3_TEXT);
        $result = $stmt->execute();
        $admin = $result->fetchArray();
        
        if (!$admin) {
            $passwordHash = $this->hashPassword(self::BOOTSTRAP_ADMIN_PASSWORD);
            
            $stmt = $this->db->prepare('
                INSERT INTO users (username, email, password_hash, salt, role, must_change_password) 
                VALUES (:username, :email, :password_hash, :salt, :role, 1)
            ');
            $stmt->bindValue(':username', 'admin', SQLITE3_TEXT);
            $stmt->bindValue(':email', 'admin@localhost', SQLITE3_TEXT);
            $stmt->bindValue(':password_hash', $passwordHash, SQLITE3_TEXT);
            $stmt->bindValue(':salt', '', SQLITE3_TEXT);
            $stmt->bindValue(':role', 'admin', SQLITE3_TEXT);
            $stmt->execute();
            
            if (!defined('APP_ENV') || APP_ENV !== 'testing') {
                error_log('SECURITY WARNING: Bootstrap admin user created. A password change is required at first sign-in.');
            }
        }
    }
    
    public function verifyUser($username, $password) {
        $stmt = $this->db->prepare('
            SELECT id, username, password_hash, salt, role, login_attempts, locked_until, must_change_password 
            FROM users 
            WHERE username = :username
        ');
        $stmt->bindValue(':username', $username, SQLITE3_TEXT);
        $result = $stmt->execute();
        $user = $result->fetchArray(SQLITE3_ASSOC);
        
        if (!$user) {
            return null;
        }
        
        // Check if account is locked
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            return null;
        }
        
        if (!$this->passwordMatches($user['password_hash'], $user['salt'] ?? '', $password)) {
            $this->incrementLoginAttempts($user['id']);
            return null;
        }

        $algo = $this->passwordAlgo();
        $needsRehash = !$this->isModernPasswordHash($user['password_hash'])
            || password_needs_rehash($user['password_hash'], $algo);
        if ($needsRehash) {
            $this->updatePasswordHash($user['id'], $this->hashPassword($password));
        }
        
        // Reset login attempts on successful login
        $this->resetLoginAttempts($user['id']);
        
        // Update last login
        $stmt = $this->db->prepare('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->bindValue(':id', $user['id'], SQLITE3_INTEGER);
        $stmt->execute();

        unset($user['password_hash'], $user['salt']);
        $user['must_change_password'] = (int) $user['must_change_password'];
        
        return $user;
    }
    
    public function getUserById($userId) {
        $stmt = $this->db->prepare('
            SELECT id, username, email, role, created_at, last_login, must_change_password 
            FROM users 
            WHERE id = :id
        ');
        $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $user = $result->fetchArray(SQLITE3_ASSOC);
        if ($user && array_key_exists('must_change_password', $user)) {
            $user['must_change_password'] = (int) $user['must_change_password'];
        }
        return $user;
    }
    
    public function updatePasswordHash(int $userId, string $passwordHash): bool {
        $stmt = $this->db->prepare('
            UPDATE users
            SET password_hash = :password_hash, salt = :salt
            WHERE id = :id
        ');
        $stmt->bindValue(':password_hash', $passwordHash, SQLITE3_TEXT);
        $stmt->bindValue(':salt', '', SQLITE3_TEXT);
        $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        return $stmt->execute() !== false;
    }

    public function updatePassword(int $userId, string $password, bool $clearMustChange = true): bool {
        $ok = $this->updatePasswordHash($userId, $this->hashPassword($password));
        if (!$ok) {
            return false;
        }
        if ($clearMustChange) {
            $stmt = $this->db->prepare('UPDATE users SET must_change_password = 0 WHERE id = :id');
            $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
            return $stmt->execute() !== false;
        }
        return true;
    }

    public function createUser($username, $password, $email) {
        $passwordHash = $this->hashPassword($password);
        
        $stmt = $this->db->prepare('
            INSERT INTO users (username, email, password_hash, salt, must_change_password) 
            VALUES (:username, :email, :password_hash, :salt, 0)
        ');
        
        $stmt->bindValue(':username', $username, SQLITE3_TEXT);
        $stmt->bindValue(':email', $email, SQLITE3_TEXT);
        $stmt->bindValue(':password_hash', $passwordHash, SQLITE3_TEXT);
        $stmt->bindValue(':salt', '', SQLITE3_TEXT);
        
        try {
            $stmt->execute();
            return $this->db->lastInsertRowID();
        } catch (Exception $e) {
            error_log("User creation failed: " . $e->getMessage());
            return false;
        }
    }
    
    public function hasUsers() {
        $result = $this->db->querySingle('SELECT COUNT(*) FROM users');
        return $result > 0;
    }
    
    private function incrementLoginAttempts($userId) {
        $stmt = $this->db->prepare('
            UPDATE users 
            SET login_attempts = login_attempts + 1,
                locked_until = CASE 
                    WHEN login_attempts >= 4 THEN datetime("now", "+15 minutes")
                    ELSE locked_until 
                END
            WHERE id = :id
        ');
        $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $stmt->execute();
    }
    
    private function resetLoginAttempts($userId) {
        $stmt = $this->db->prepare('
            UPDATE users 
            SET login_attempts = 0, locked_until = NULL 
            WHERE id = :id
        ');
        $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $stmt->execute();
    }
    
    // Widget data methods
    public function getWidgetData($userId, $widgetType, $dataKey) {
        $stmt = $this->db->prepare('
            SELECT data_value 
            FROM widget_data 
            WHERE user_id = :user_id AND widget_type = :widget_type AND data_key = :data_key
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_type', $widgetType, SQLITE3_TEXT);
        $stmt->bindValue(':data_key', $dataKey, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        return $row ? $row['data_value'] : false;
    }
    
    public function setWidgetData($userId, $widgetType, $dataKey, $dataValue) {
        $stmt = $this->db->prepare('
            INSERT OR REPLACE INTO widget_data (user_id, widget_type, data_key, data_value, updated_at)
            VALUES (:user_id, :widget_type, :data_key, :data_value, CURRENT_TIMESTAMP)
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_type', $widgetType, SQLITE3_TEXT);
        $stmt->bindValue(':data_key', $dataKey, SQLITE3_TEXT);
        $stmt->bindValue(':data_value', $dataValue, SQLITE3_TEXT);
        return $stmt->execute();
    }
    
    // App settings methods
    public function getAppSetting($userId, $settingKey) {
        $stmt = $this->db->prepare('
            SELECT setting_value 
            FROM app_settings 
            WHERE user_id = :user_id AND setting_key = :setting_key
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':setting_key', $settingKey, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        return $row ? $row['setting_value'] : null;
    }
    
    public function setAppSetting($userId, $settingKey, $settingValue) {
        $stmt = $this->db->prepare('
            INSERT OR REPLACE INTO app_settings (user_id, setting_key, setting_value)
            VALUES (:user_id, :setting_key, :setting_value)
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':setting_key', $settingKey, SQLITE3_TEXT);
        $stmt->bindValue(':setting_value', $settingValue, SQLITE3_TEXT);
        return $stmt->execute();
    }
    
    // Widget config methods
    public function getWidgetConfigs($userId) {
        $stmt = $this->db->prepare('
            SELECT widget_type, widget_uid, position_column, position_index, settings
            FROM widget_configs 
            WHERE user_id = :user_id
            ORDER BY position_column, position_index
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $result = $stmt->execute();
        
        $configs = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $configs[] = $row;
        }
        return $configs;
    }
    
    public function setWidgetConfig($userId, $widgetType, $widgetUid, $positionColumn, $positionIndex, $settings = null) {
        $stmt = $this->db->prepare('
            INSERT OR REPLACE INTO widget_configs (user_id, widget_type, widget_uid, position_column, position_index, settings)
            VALUES (:user_id, :widget_type, :widget_uid, :position_column, :position_index, :settings)
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_type', $widgetType, SQLITE3_TEXT);
        $stmt->bindValue(':widget_uid', $widgetUid, SQLITE3_TEXT);
        $stmt->bindValue(':position_column', $positionColumn, SQLITE3_TEXT);
        $stmt->bindValue(':position_index', $positionIndex, SQLITE3_INTEGER);
        $stmt->bindValue(':settings', $settings, SQLITE3_TEXT);
        return $stmt->execute();
    }
    
    public function removeWidgetConfig($userId, $widgetUid) {
        $stmt = $this->db->prepare('
            DELETE FROM widget_configs 
            WHERE user_id = :user_id AND widget_uid = :widget_uid
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_uid', $widgetUid, SQLITE3_TEXT);
        return $stmt->execute();
    }
    
    // Session methods
    public function createSession($sessionId, $userId, $ipAddress, $userAgent, $expiresAt) {
        $stmt = $this->db->prepare('
            INSERT OR REPLACE INTO sessions (session_id, user_id, ip_address, user_agent, expires_at)
            VALUES (:session_id, :user_id, :ip_address, :user_agent, :expires_at)
        ');
        $stmt->bindValue(':session_id', $sessionId, SQLITE3_TEXT);
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':ip_address', $ipAddress, SQLITE3_TEXT);
        $stmt->bindValue(':user_agent', $userAgent, SQLITE3_TEXT);
        $stmt->bindValue(':expires_at', $expiresAt, SQLITE3_TEXT);
        return $stmt->execute();
    }
    
    public function getSession($sessionId) {
        $stmt = $this->db->prepare('
            SELECT s.*, u.username, u.role 
            FROM sessions s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.session_id = :session_id AND s.expires_at > CURRENT_TIMESTAMP
        ');
        $stmt->bindValue(':session_id', $sessionId, SQLITE3_TEXT);
        $result = $stmt->execute();
        return $result->fetchArray(SQLITE3_ASSOC);
    }
    
    public function deleteSession($sessionId) {
        $stmt = $this->db->prepare('DELETE FROM sessions WHERE session_id = :session_id');
        $stmt->bindValue(':session_id', $sessionId, SQLITE3_TEXT);
        return $stmt->execute();
    }
    
    public function cleanupExpiredSessions() {
        $stmt = $this->db->prepare('DELETE FROM sessions WHERE expires_at <= CURRENT_TIMESTAMP');
        return $stmt->execute();
    }
    
    public function getOAuthToken($userId, $provider) {
        $stmt = $this->db->prepare('
            SELECT access_token, refresh_token, expires_at
            FROM oauth_tokens
            WHERE user_id = :user_id AND provider = :provider
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':provider', $provider, SQLITE3_TEXT);
        $result = $stmt->execute();
        $token = $result->fetchArray(SQLITE3_ASSOC);
        
        return $token ?: null;
    }
    
    public function storeOAuthToken($userId, $provider, $accessToken, $refreshToken, $expiresAt) {
        $stmt = $this->db->prepare('
            INSERT OR REPLACE INTO oauth_tokens
            (user_id, provider, access_token, refresh_token, expires_at, updated_at)
            VALUES (:user_id, :provider, :access_token, :refresh_token, :expires_at, datetime("now"))
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':provider', $provider, SQLITE3_TEXT);
        $stmt->bindValue(':access_token', $accessToken, SQLITE3_TEXT);
        $stmt->bindValue(':refresh_token', $refreshToken, SQLITE3_TEXT);
        $stmt->bindValue(':expires_at', $expiresAt, SQLITE3_TEXT);
        
        return $stmt->execute();
    }
    
    public function deleteOAuthToken($userId, $provider) {
        $stmt = $this->db->prepare('
            DELETE FROM oauth_tokens
            WHERE user_id = :user_id AND provider = :provider
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':provider', $provider, SQLITE3_TEXT);
        
        return $stmt->execute();
    }
    
    /**
     * Get cached widget data
     * @param int $userId
     * @param string $widgetName
     * @return array|null Returns array with 'content' and 'last_updated' or null if not found
     */
    public function getWidgetCache($userId, $widgetName) {
        $stmt = $this->db->prepare('
            SELECT content, last_updated
            FROM widget_cache
            WHERE user_id = :user_id AND widget_name = :widget_name
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_name', $widgetName, SQLITE3_TEXT);
        $result = $stmt->execute();
        $cache = $result->fetchArray(SQLITE3_ASSOC);
        
        if ($cache) {
            return [
                'content' => json_decode($cache['content'], true),
                'last_updated' => $cache['last_updated']
            ];
        }
        
        return null;
    }
    
    /**
     * Store widget data in cache
     * @param int $userId
     * @param string $widgetName
     * @param array $content
     * @return bool
     */
    public function setWidgetCache($userId, $widgetName, $content) {
        $stmt = $this->db->prepare('
            INSERT OR REPLACE INTO widget_cache (user_id, widget_name, content, last_updated)
            VALUES (:user_id, :widget_name, :content, datetime("now"))
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_name', $widgetName, SQLITE3_TEXT);
        $stmt->bindValue(':content', json_encode($content), SQLITE3_TEXT);
        
        return $stmt->execute() !== false;
    }
    
    /**
     * Delete cached widget data
     * @param int $userId
     * @param string $widgetName
     * @return bool
     */
    public function deleteWidgetCache($userId, $widgetName) {
        $stmt = $this->db->prepare('
            DELETE FROM widget_cache
            WHERE user_id = :user_id AND widget_name = :widget_name
        ');
        $stmt->bindValue(':user_id', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':widget_name', $widgetName, SQLITE3_TEXT);
        
        return $stmt->execute() !== false;
    }
}
