<?php
namespace App\Services;

use App\OAuth\BasecampProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;

class BasecampOAuthService {
    private $config;
    private $db;
    private $provider;
    
    public function __construct($config, $database) {
        $this->config = $config['oauth']['basecamp'];
        $this->db = $database;
        
        $this->provider = new BasecampProvider([
            'clientId' => $this->config['client_id'],
            'clientSecret' => $this->config['client_secret'],
            'redirectUri' => $this->config['redirect_uri']
        ]);
    }
    
    public function getAuthorizationUrl($state = null) {
        $authUrl = $this->provider->getAuthorizationUrl();
        $_SESSION['oauth_state'] = $this->provider->getState();
        return $authUrl;
    }
    
    public function handleCallback($code, $state) {
        
        if (!isset($_SESSION['oauth_state']) || $_SESSION['oauth_state'] !== $state) {
            throw new \Exception('Invalid OAuth state');
        }
        
        unset($_SESSION['oauth_state']);
        
        try {
            $accessToken = $this->provider->getAccessToken('authorization_code', [
                'code' => $code
            ]);
            
            $userId = $_SESSION['user_id'] ?? null;
            
            if (!$userId) {
                throw new \Exception('User not authenticated');
            }
            
            $tokenData = [
                'access_token' => $accessToken->getToken(),
                'refresh_token' => $accessToken->getRefreshToken(),
                'expires_at' => date('Y-m-d H:i:s', $accessToken->getExpires())
            ];
            
            
            $storeResult = $this->storeTokens($userId, $tokenData);
            
            
            return $tokenData;
        } catch (IdentityProviderException $e) {
            throw new \Exception('Failed to get access token: ' . $e->getMessage());
        }
    }
    
    public function refreshAccessToken($userId) {
        $tokens = $this->getStoredTokens($userId);
        
        if (!$tokens || !isset($tokens['refresh_token'])) {
            return null;
        }
        
        try {
            $newAccessToken = $this->provider->getAccessToken('refresh_token', [
                'refresh_token' => $tokens['refresh_token']
            ]);
            
            $tokenData = [
                'access_token' => $newAccessToken->getToken(),
                'refresh_token' => $newAccessToken->getRefreshToken(),
                'expires_at' => date('Y-m-d H:i:s', $newAccessToken->getExpires())
            ];
            
            $this->storeTokens($userId, $tokenData);
            
            return $tokenData;
        } catch (IdentityProviderException $e) {
            error_log("Basecamp token refresh failed: " . $e->getMessage());
            return null;
        }
    }
    
    public function getAccessToken($userId) {
        
        $tokens = $this->getStoredTokens($userId);
        
        
        if (!$tokens) {
            return null;
        }
        
        if (isset($tokens['expires_at']) && time() >= strtotime($tokens['expires_at'])) {
            $refreshed = $this->refreshAccessToken($userId);
            return $refreshed ? $refreshed['access_token'] : null;
        }
        
        $accessToken = $tokens['access_token'] ?? null;
        
        
        return $accessToken;
    }
    
    public function getAuthorization($accessToken) {
        try {
            $token = new \League\OAuth2\Client\Token\AccessToken([
                'access_token' => $accessToken
            ]);
            
            $resourceOwner = $this->provider->getResourceOwner($token);
            return $resourceOwner->toArray();
        } catch (IdentityProviderException $e) {
            error_log('Failed to get authorization: ' . $e->getMessage());
            return null;
        }
    }
    
    private function storeTokens($userId, $tokenData) {
        $expiresAt = isset($tokenData['expires_at']) 
            ? $tokenData['expires_at'] 
            : date('Y-m-d H:i:s', time() + (14 * 24 * 60 * 60));
        
        
        $result = $this->db->storeOAuthToken(
            $userId,
            'basecamp',
            $tokenData['access_token'] ?? '',
            $tokenData['refresh_token'] ?? '',
            $expiresAt
        );
        
        
        return $result;
    }
    
    private function getStoredTokens($userId) {
        return $this->db->getOAuthToken($userId, 'basecamp');
    }
    
    public function revokeAccess($userId) {
        $this->db->deleteOAuthToken($userId, 'basecamp');
    }
}
