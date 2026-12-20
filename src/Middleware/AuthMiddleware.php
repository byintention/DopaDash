<?php
/**
 * Auth Middleware
 * Protects routes, checks for logged-in user
 */

class AuthMiddleware {
    private $authService;
    
    public function __construct(AuthService $authService) {
        $this->authService = $authService;
    }
    
    /**
     * Handle authentication check
     */
    public function handle() {
        if (!$this->authService->isAuthenticated()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Authentication required']);
            exit;
        }

        $user = $this->authService->getAuthenticatedUser();
        if ($user && !empty($user['must_change_password'])) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode([
                'error' => 'Password change required',
                'must_change_password' => true
            ]);
            exit;
        }
        
        return true;
    }
    
    /**
     * Check if user has specific role
     */
    public function hasRole($role) {
        $user = $this->authService->getAuthenticatedUser();
        return $user && $user['role'] === $role;
    }
    
    /**
     * Require specific role
     */
    public function requireRole($role) {
        if (!$this->hasRole($role)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Insufficient permissions']);
            exit;
        }
        
        return true;
    }
}
