<?php
/**
 * Authentication Controller
 * Handles login/logout logic and sessions
 */

class AuthController {
    private $authService;
    private $config;
    
    public function __construct(AuthService $authService, array $config = []) {
        $this->authService = $authService;
        $this->config = $config;
    }
    
    /**
     * Handle login request
     */
    public function login() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['error' => 'Method not allowed'], 405);
            return;
        }
        
        // Read JSON request body
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        // Fallback to $_POST for form-encoded requests
        $username = $data['username'] ?? $_POST['username'] ?? '';
        $password = $data['password'] ?? $_POST['password'] ?? '';
        
        if (empty($username) || empty($password)) {
            $this->respond(['error' => 'Username and password required'], 400);
            return;
        }
        
        try {
            $user = $this->authService->login($username, $password);
            if ($user) {
                $sessionLifetime = $this->config['session_lifetime'] ?? 7200;
                $expiresAt = time() + (int) $sessionLifetime;
                $_SESSION['expires_at'] = $expiresAt;
                $this->respond([
                    'success' => true,
                    'user' => [
                        'username' => $username,
                        'role' => $user['role'],
                        'must_change_password' => !empty($user['must_change_password'])
                    ],
                    'session_expires_at' => $expiresAt
                ]);
            } else {
                $this->respond(['error' => 'Invalid credentials'], 401);
            }
        } catch (Exception $e) {
            $this->respond(['error' => 'Authentication failed'], 500);
        }
    }
    
    /**
     * Handle logout request
     */
    public function logout() {
        try {
            $this->authService->logout();
            $this->respond(['success' => true]);
        } catch (Exception $e) {
            $this->respond(['error' => 'Logout failed'], 500);
        }
    }
    
    /**
     * Get current user info
     */
    public function currentUser() {
        $user = $this->authService->getAuthenticatedUser();
        if ($user) {
            if (isset($user['must_change_password'])) {
                $user['must_change_password'] = (bool) $user['must_change_password'];
            }
            $this->respond([
                'user' => $user,
                'session_expires_at' => $_SESSION['expires_at'] ?? null
            ]);
        } else {
            $this->respond(['error' => 'Not authenticated'], 401);
        }
    }
    
    /**
     * Change password for the authenticated user
     */
    public function changePassword() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['error' => 'Method not allowed'], 405);
            return;
        }

        $user = $this->authService->getAuthenticatedUser();
        if (!$user) {
            $this->respond(['error' => 'Not authenticated'], 401);
            return;
        }

        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        $currentPassword = $data['current_password'] ?? $_POST['current_password'] ?? '';
        $newPassword = $data['new_password'] ?? $_POST['new_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '') {
            $this->respond(['error' => 'Current and new password are required'], 400);
            return;
        }

        $result = $this->authService->changePassword($user['id'], $currentPassword, $newPassword);
        if (!$result['ok']) {
            $this->respond(['error' => $result['error']], 400);
            return;
        }

        $this->respond(['success' => true, 'must_change_password' => false]);
    }

    /**
     * Send JSON response
     */
    private function respond($data, $code = 200) {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}
