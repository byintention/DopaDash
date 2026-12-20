<?php
namespace App\Controllers;

use App\Services\BasecampOAuthService;

class OAuthController extends \BaseController {
    private $oauthService;
    
    public function __construct() {
        global $appConfig, $dashboardDB;
        $this->oauthService = new BasecampOAuthService($appConfig, $dashboardDB);
    }
    
    public function basecampAuthorize() {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        
        $authUrl = $this->oauthService->getAuthorizationUrl();
        header('Location: ' . $authUrl);
        exit;
    }
    
    public function basecampCallback() {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        
        $code = $_GET['code'] ?? null;
        $state = $_GET['state'] ?? null;
        
        if (!$code || !$state) {
            $_SESSION['error'] = 'OAuth callback missing required parameters';
            header('Location: /');
            exit;
        }
        
        try {
            $this->oauthService->handleCallback($code, $state);
            $_SESSION['success'] = 'Successfully connected to Basecamp!';
        } catch (\Exception $e) {
            error_log("Basecamp OAuth callback error: " . $e->getMessage());
            $_SESSION['error'] = 'Failed to connect to Basecamp: ' . $e->getMessage();
        }
        
        header('Location: /');
        exit;
    }
    
    public function basecampDisconnect() {
        if (!isset($_SESSION['user_id'])) {
            $this->respond(['error' => 'Not authenticated'], 401);
            return;
        }
        
        try {
            $this->oauthService->revokeAccess($_SESSION['user_id']);
            $this->respond(['success' => true, 'message' => 'Disconnected from Basecamp']);
        } catch (\Exception $e) {
            error_log("Basecamp disconnect error: " . $e->getMessage());
            $this->respond(['error' => 'Failed to disconnect'], 500);
        }
    }
}
