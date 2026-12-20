<?php
/**
 * Authentication Service
 * Core logic for user authentication and session management
 */

class AuthService {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    /**
     * Check if user is authenticated
     */
    public function isAuthenticated() {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Verify session exists in database
        if ($this->db) {
            $session = $this->db->getSession(session_id());
            return $session !== false;
        }
        
        return false;
    }
    
    /**
     * Get current authenticated user
     */
    public function getAuthenticatedUser() {
        if (!$this->isAuthenticated()) {
            return null;
        }
        
        if ($this->db && isset($_SESSION['user_id'])) {
            return $this->db->getUserById($_SESSION['user_id']);
        }
        return null;
    }
    
    /**
     * Authenticate user with credentials
     */
    public function login($username, $password) {
        if (!$this->db) {
            throw new Exception('Database not available');
        }
        
        $user = $this->db->verifyUser($username, $password);
        if ($user) {
            $previousSessionId = session_id();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $sessionId = session_id();
            if ($previousSessionId !== '' && $previousSessionId !== $sessionId) {
                $this->db->deleteSession($previousSessionId);
            }

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $username;
            $_SESSION['role'] = $user['role'];
            $_SESSION['auth_time'] = time();
            $_SESSION['must_change_password'] = !empty($user['must_change_password']);
            
            $expiresAt = date('Y-m-d H:i:s', time() + 7200); // 2 hours
            $this->db->createSession(
                $sessionId,
                $user['id'],
                $_SERVER['REMOTE_ADDR'] ?? '',
                $_SERVER['HTTP_USER_AGENT'] ?? '',
                $expiresAt
            );
            
            return $user;
        }
        
        return false;
    }

    /**
     * Change the current user's password and clear the forced-change flag.
     */
    public function changePassword($userId, $currentPassword, $newPassword) {
        if (!$this->db) {
            throw new Exception('Database not available');
        }

        $user = $this->db->getUserById($userId);
        if (!$user) {
            return ['ok' => false, 'error' => 'User not found'];
        }

        $policyError = $this->validateNewPassword($newPassword, $currentPassword);
        if ($policyError !== null) {
            return ['ok' => false, 'error' => $policyError];
        }

        $verified = $this->db->verifyUser($user['username'], $currentPassword);
        if (!$verified) {
            return ['ok' => false, 'error' => 'Current password is incorrect'];
        }

        if (!$this->db->updatePassword((int) $userId, $newPassword, true)) {
            return ['ok' => false, 'error' => 'Failed to update password'];
        }

        $_SESSION['must_change_password'] = false;
        return ['ok' => true];
    }

    public function validateNewPassword(string $password, ?string $currentPassword = null): ?string {
        if (strlen($password) < SecureDashboardDB::MIN_PASSWORD_LENGTH) {
            return 'Password must be at least ' . SecureDashboardDB::MIN_PASSWORD_LENGTH . ' characters';
        }
        if ($currentPassword !== null && hash_equals($currentPassword, $password)) {
            return 'New password must be different from the current password';
        }
        if (hash_equals(SecureDashboardDB::BOOTSTRAP_ADMIN_PASSWORD, $password)) {
            return 'Choose a password other than the bootstrap default';
        }
        return null;
    }
    
    /**
     * Logout user and destroy session
     */
    public function logout() {
        // Remove session from database
        if ($this->db && isset($_SESSION['user_id'])) {
            $this->db->deleteSession(session_id());
        }
        
        // Clear all session variables
        $_SESSION = [];
        
        // Destroy the session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
