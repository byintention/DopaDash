<?php
/**
 * API Controller
 * Handles all /api requests dynamically with modular widget system
 */

class ApiController extends BaseController {
    private $db;
    private $authService;
    
    public function __construct($database, AuthService $authService) {
        $this->db = $database;
        $this->authService = $authService;
    }
    
    /**
     * Handle dynamic widget requests
     */
    public function handleWidgetRequest() {
        $widgetName = $_GET['widget'] ?? '';

        // Session is already read-only and auto-closed (via 'read_and_close' in index.php)
        // This means no session locking - requests can run in parallel!
        $this->requireAuth();
        
        // Get the requested widget name from the URL, e.g., /api/services/widgets/basecamp

        if (!$widgetName) {
            $this->fail('Widget name not specified');
            return;
        }

        $widgetName = $this->sanitizeWidgetKey($widgetName);
        if ($widgetName === null) {
            $this->fail('Invalid widget name');
            return;
        }

        // Convert widget name to camelCase class name
        // Examples: serverstatus -> ServerStatus, timetracking -> TimeTracking, basecamp -> Basecamp
        $className = $this->convertToCamelCase($widgetName);
        $widgetClass = "App\\Services\\Widgets\\" . $className . "Widget";

        if (!class_exists($widgetClass)) {
            // Load the interface first
            require_once __DIR__ . '/../Services/WidgetInterface.php';
            
            // Load BasecampOAuthService if loading Basecamp widget
            if ($widgetName === 'basecamp') {
                require_once __DIR__ . '/../Services/BasecampOAuthService.php';
            }
            
            // Try to load the class file directly
            $widgetFile = __DIR__ . '/../Services/Widgets/' . $className . 'Widget.php';
            if (file_exists($widgetFile)) {
                require_once $widgetFile;
            }
        }

        if (!class_exists($widgetClass)) {
            $this->fail('Widget not found', 404);
            return;
        }

        try {
            $widget = new $widgetClass();

            // Check if it's a valid widget
            if (!$widget instanceof \App\Services\WidgetInterface) {
                $this->fail('Invalid widget type', 500);
                return;
            }

            // Check for force refresh parameter
            $forceRefresh = isset($_GET['refresh']) && $_GET['refresh'] === 'true';
            
            // Run the widget and return the data
            // BasecampWidget supports forceRefresh parameter
            if ($widgetName === 'basecamp' && method_exists($widget, 'getData')) {
                $data = $widget->getData($forceRefresh);
            } else {
                $data = $widget->getData();
            }
            $this->respond([$widget->getName() => $data]);
        } catch (Exception $e) {
            $this->fail('Widget error: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Convert widget name to camelCase class name
     * Examples: serverstatus -> ServerStatus, timetracking -> TimeTracking, basecamp -> Basecamp
     */
    private function convertToCamelCase($name) {
        // Handle dash-separated names (e.g., server-status -> ServerStatus)
        if (strpos($name, '-') !== false) {
            $parts = explode('-', $name);
            return implode('', array_map('ucfirst', $parts));
        }
        
        // Handle lowercase concatenated names (e.g., serverstatus -> ServerStatus)
        // Try to detect word boundaries by looking for common patterns
        $patterns = [
            'serverstatus' => 'ServerStatus',
            'timetracking' => 'TimeTracking',
            'basecamp' => 'Basecamp',
            'wordpresscve' => 'WordPressCve',
        ];
        
        if (isset($patterns[strtolower($name)])) {
            return $patterns[strtolower($name)];
        }
        
        // Fallback: try to detect camelCase boundaries
        // Split on transitions from lowercase to uppercase
        $parts = preg_split('/(?=[A-Z])/', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (count($parts) > 1) {
            return implode('', array_map('ucfirst', array_map('strtolower', $parts)));
        }
        
        // Default: just capitalize first letter
        return ucfirst($name);
    }
    
    /**
     * List available widgets (service-based)
     */
    public function listServiceWidgets() {
        $widgetsPath = __DIR__ . '/../Services/Widgets';
        $widgets = [];
        
        if (is_dir($widgetsPath)) {
            $files = scandir($widgetsPath);
            foreach ($files as $file) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'php' && $file !== 'WidgetInterface.php') {
                    $className = pathinfo($file, PATHINFO_FILENAME);
                    // Convert class name back to lowercase identifier (no dashes)
                    // ServerStatusWidget -> serverstatus, TimeTrackingWidget -> timetracking
                    $baseName = str_replace('Widget', '', $className);
                    // Simply convert to lowercase - camelCase becomes all lowercase
                    $identifier = strtolower($baseName);
                    
                    // Instantiate widget to get display name
                    $fullClassName = "App\\Services\\Widgets\\{$className}";
                    $displayName = ucfirst($identifier); // fallback
                    
                    if (class_exists($fullClassName)) {
                        try {
                            $widgetInstance = new $fullClassName();
                            if (method_exists($widgetInstance, 'getDisplayName')) {
                                $displayName = $widgetInstance->getDisplayName();
                            }
                        } catch (\Exception $e) {
                            // Use fallback display name if instantiation fails
                        }
                    }
                    
                    $widgets[] = [
                        'id' => $identifier,
                        'displayName' => $displayName
                    ];
                }
            }
        }
        
        $this->respond(['widgets' => $widgets]);
    }
    
    /**
     * Handle widget data read (legacy)
     */
    public function readWidgetData() {
        $this->requireAuth();
        
        $widget = $_GET['widget'] ?? '';
        $path = $_GET['path'] ?? '';

        $widget = $this->sanitizeWidgetKey($widget);
        $path = $this->sanitizeDataPath($path);
        
        if (empty($widget) || empty($path)) {
            $this->fail('Missing widget or path');
            return;
        }
        
        $userId = $_SESSION['user_id'];
        
        
        $data = $this->db->getWidgetData($userId, $widget, $path);
        
        
        // If data exists, it's already a JSON string from the database
        // We need to decode it first, then re-encode it so axios can parse it properly
        if ($data !== false) {
            // Decode the JSON string from database
            $decoded = json_decode($data, true);
            if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                // If decoding fails, return empty array
                $this->respond([]);
                return;
            }
            // Re-encode it properly so axios can parse it
            $this->respond($decoded !== null ? $decoded : []);
        } else {
            // Return empty array if no data
            $this->respond([]);
        }
    }
    
    /**
     * Handle widget data write (legacy)
     */
    public function writeWidgetData() {
        $this->requireAuth();
        
        $widget = $_GET['widget'] ?? '';
        $path = $_GET['path'] ?? '';

        $widget = $this->sanitizeWidgetKey($widget);
        $path = $this->sanitizeDataPath($path);
        
        if (empty($widget) || empty($path)) {
            $this->fail('Missing widget or path');
            return;
        }
        
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        
        if ($data === null) {
            $this->fail('Invalid JSON');
            return;
        }
        
        $userId = $_SESSION['user_id'];
        $jsonData = json_encode($data);
        
        
        $success = $this->db->setWidgetData($userId, $widget, $path, $jsonData);
        
        if ($success) {
            $verifyData = $this->db->getWidgetData($userId, $widget, $path);
        }
        
        if ($success) {
            $this->respond(['success' => true]);
        } else {
            $this->fail('Failed to save data', 500);
        }
    }
    
    /**
     * Check URL status for server monitoring
     */
    public function checkUrl() {
        $url = $_GET['url'] ?? '';
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            $this->fail('Invalid URL', 400);
            return;
        }
        
        $start = microtime(true);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        $ms = round((microtime(true) - $start) * 1000);
        
        $this->respond([
            'ok' => $httpCode >= 200 && $httpCode < 400,
            'status' => $httpCode ?: null,
            'ms' => $ms,
            'error' => $error ?: null
        ]);
    }
    
    /**
     * Handle app settings read
     */
    public function readAppSettings() {
        $this->requireAuth();
        
        $userId = $_SESSION['user_id'];
        
        // Get all settings for user
        $settings = [
            'bgImage' => $this->db->getAppSetting($userId, 'bgImage') ?? '',
            'btnColor' => $this->db->getAppSetting($userId, 'btnColor') ?? '',
            'widgetPositions' => $this->db->getAppSetting($userId, 'widgetPositions') ?? ''
        ];
        
        $this->respond($settings);
    }
    
    /**
     * Handle app settings write
     */
    public function writeAppSettings() {
        $this->requireAuth();
        
        $input = file_get_contents('php://input');
        $settings = json_decode($input, true);
        
        if ($settings === null) {
            $this->fail('Invalid JSON');
            return;
        }
        
        $userId = $_SESSION['user_id'];
        
        // Save each setting with validation
        foreach ($settings as $key => $value) {
            // Validate and sanitize bgImage URL
            if ($key === 'bgImage') {
                $value = trim($value);
                // Only save if it's a valid URL or empty string
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_URL)) {
                    continue; // Skip invalid URLs
                }
            }
            
            if ($key === 'widgetPositions') {
                if (is_array($value)) {
                    $value = json_encode($value);
                }
                if (!is_string($value)) {
                    continue;
                }
                
                $decoded = json_decode($value, true);
                if ($value !== '' && json_last_error() !== JSON_ERROR_NONE) {
                    continue;
                }
                
                if ($value === '') {
                    $decoded = [];
                }
                
                if ($decoded !== null && !is_array($decoded)) {
                    continue;
                }
            }
            
            $this->db->setAppSetting($userId, $key, $value);
        }
        
        $this->respond(['success' => true]);
    }
    
    /**
     * Handle widget configs read
     */
    public function readWidgetConfigs() {
        $this->requireAuth();
        
        $userId = $_SESSION['user_id'];
        $configs = $this->db->getWidgetConfigs($userId);
        
        $this->respond($configs);
    }
    
    /**
     * Handle widget config write
     */
    public function writeWidgetConfigs() {
        $this->requireAuth();
        
        $input = file_get_contents('php://input');
        $configs = json_decode($input, true);
        
        if ($configs === null) {
            $this->fail('Invalid JSON');
            return;
        }
        
        if (!is_array($configs)) {
            $this->fail('Invalid widget configs');
            return;
        }
        
        $userId = $_SESSION['user_id'];
        $configs = $this->sanitizeWidgetConfigs($configs);
        
        // Get existing configs to know which ones to delete
        $existingConfigs = $this->db->getWidgetConfigs($userId);
        $existingUids = array_map(function($config) {
            return $config['widget_uid'];
        }, $existingConfigs);
        
        // Get UIDs from new configs
        $newUids = array_map(function($config) {
            return $config['uid'];
        }, $configs);
        
        // Delete configs that are no longer in the new list
        $uidsToDelete = array_diff($existingUids, $newUids);
        foreach ($uidsToDelete as $uid) {
            $this->db->removeWidgetConfig($userId, $uid);
        }
        
        // Save new/updated configs
        foreach ($configs as $config) {
            $this->db->setWidgetConfig(
                $userId,
                $config['type'],
                $config['uid'],
                $config['position']['column'],
                $config['position']['index'],
                json_encode($config['settings'] ?? [])
            );
        }
        
        $this->respond(['success' => true]);
    }

    private function sanitizeWidgetConfigs(array $configs): array {
        $sanitized = [];
        
        foreach ($configs as $config) {
            if (!is_array($config)) {
                continue;
            }
            
            $normalized = $this->normalizeWidgetConfig($config);
            if ($normalized !== null) {
                $sanitized[] = $normalized;
            }
        }
        
        return $sanitized;
    }
    
    private function normalizeWidgetConfig(array $config): ?array {
        $type = $this->sanitizeWidgetType($config['type'] ?? '');
        $uid = $this->sanitizeWidgetUid($config['uid'] ?? '');
        
        $position = $config['position'] ?? [];
        $column = $this->sanitizeWidgetColumn($position['column'] ?? '');
        $index = $this->sanitizeWidgetIndex($position['index'] ?? null);
        
        if ($type === '' || $uid === '' || $column === '' || $index === null) {
            return null;
        }
        
        $settings = $config['settings'] ?? [];
        if (!is_array($settings)) {
            $settings = [];
        }
        
        return [
            'type' => $type,
            'uid' => $uid,
            'position' => [
                'column' => $column,
                'index' => $index
            ],
            'settings' => $settings
        ];
    }
    
    private function sanitizeWidgetType(string $type): string {
        $type = trim($type);
        if (preg_match('/^widget-[a-z0-9-]+$/', $type) !== 1) {
            return '';
        }
        return $type;
    }
    
    private function sanitizeWidgetUid(string $uid): string {
        $uid = trim($uid);
        if (preg_match('/^[A-Za-z0-9_-]+$/', $uid) !== 1) {
            return '';
        }
        return $uid;
    }
    
    private function sanitizeWidgetColumn(string $column): string {
        $column = trim($column);
        if (!in_array($column, ['left', 'right'], true)) {
            return '';
        }
        return $column;
    }
    
    private function sanitizeWidgetIndex($index): ?int {
        if (!is_numeric($index)) {
            return null;
        }
        
        $index = (int) $index;
        if ($index < 0) {
            return null;
        }
        
        return $index;
    }
    
    /**
            $dirs = scandir($widgetsPath);
            foreach ($dirs as $dir) {
                if ($dir !== '.' && $dir !== '..' && is_dir($widgetsPath . '/' . $dir)) {
                    $widgets[] = $dir;
                }
            }
        }
        
        $this->respond(['widgets' => $widgets]);
    }
    
    /**
     * Test authentication
     */
    public function testAuth() {
        if ($this->authService->isAuthenticated()) {
            $this->respond(['authenticated' => true]);
        } else {
            $this->respond(['authenticated' => false]);
        }
    }
    
    /**
     * Test session
     */
    public function sessionTest() {
        $this->requireAuth();
        $this->respond(['session_id' => session_id()]);
    }
    
    /**
     * Require authentication
     */
    private function requireAuth() {
        if (!$this->authService->isAuthenticated()) {
            $this->respond(['error' => 'Authentication required'], 401);
        }
    }

    private function sanitizeWidgetKey($widget): ?string {
        if (!is_string($widget)) {
            return null;
        }
        $widget = trim($widget);
        if ($widget === '') {
            return null;
        }
        if (!preg_match('/^[a-z0-9-]+$/', $widget)) {
            return null;
        }
        return $widget;
    }

    private function sanitizeDataPath($path): ?string {
        if (!is_string($path)) {
            return null;
        }
        $path = trim($path);
        if ($path === '' || strpos($path, '..') !== false) {
            return null;
        }
        if (!preg_match('/^[a-zA-Z0-9_\\/\\.\\-]+$/', $path)) {
            return null;
        }
        return $path;
    }
}
