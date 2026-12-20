<?php
/**
 * Data Migration Script
 * Phase 1: Security Overhaul
 * Migrates data from JSON files to secure database
 */

require_once __DIR__ . '/database.php';

$dashboardDB = new SecureDashboardDB();

class DataMigrator {
    private $db;
    private $dataDir;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
        $this->dataDir = __DIR__ . '/../data';
    }
    
    public function migrateAll() {
        echo "Starting data migration...\n";
        
        // Get admin user (user_id = 1)
        $adminUser = $this->db->getUserById(1);
        if (!$adminUser) {
            echo "Error: Admin user not found\n";
            return false;
        }
        
        $userId = $adminUser['id'];
        echo "Migrating data for user: {$adminUser['username']} (ID: $userId)\n";
        
        // Migrate widget data
        $this->migrateWidgetData($userId);
        
        // Migrate app settings (from localStorage simulation)
        $this->migrateAppSettings($userId);
        
        echo "Migration completed!\n";
        return true;
    }
    
    private function migrateWidgetData($userId) {
        echo "Migrating widget data...\n";
        
        if (!is_dir($this->dataDir)) {
            echo "No data directory found, skipping widget data migration\n";
            return;
        }
        
        $widgetDirs = glob($this->dataDir . '/widget-*', GLOB_ONLYDIR);
        
        foreach ($widgetDirs as $widgetDir) {
            $widgetType = basename($widgetDir);
            echo "  Processing widget: $widgetType\n";
            
            $this->migrateWidgetDirectory($userId, $widgetType, $widgetDir);
        }
    }
    
    private function migrateWidgetDirectory($userId, $widgetType, $widgetDir) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($widgetDir),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'json') {
                $relativePath = str_replace([$widgetDir . '/', '.json'], ['', ''], $file->getPathname());
                $dataKey = str_replace('/', '-', $relativePath);
                
                $content = file_get_contents($file->getPathname());
                if ($content !== false) {
                    $this->db->setWidgetData($userId, $widgetType, $dataKey, $content);
                    echo "    Migrated: $widgetType/$dataKey\n";
                }
            }
        }
    }
    
    private function migrateAppSettings($userId) {
        echo "Migrating app settings...\n";
        
        // Default settings (would normally come from localStorage)
        $defaultSettings = [
            'bgImage' => '',
            'btnColor' => '',
            'dashboard' => json_encode([]) // Empty dashboard layout
        ];
        
        foreach ($defaultSettings as $key => $value) {
            $this->db->setAppSetting($userId, $key, $value);
            echo "  Migrated setting: $key\n";
        }
    }
    
    public function cleanupOldData() {
        echo "Cleaning up old data files...\n";
        
        if (is_dir($this->dataDir)) {
            $this->recursiveDelete($this->dataDir);
            echo "  Removed data directory\n";
        }
        
        // Remove old database file if it exists
        $oldDb = __DIR__ . '/../dashboard.db';
        if (file_exists($oldDb)) {
            unlink($oldDb);
            echo "  Removed old database file\n";
        }
        
        echo "Cleanup completed!\n";
    }
    
    private function recursiveDelete($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = "$dir/$file";
            if (is_dir($path)) {
                $this->recursiveDelete($path);
                rmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}

// Run migration if executed directly
if (php_sapi_name() === 'cli') {
    try {
        $migrator = new DataMigrator();
        
        if (isset($argv[1]) && $argv[1] === '--cleanup') {
            $migrator->migrateAll();
            $migrator->cleanupOldData();
        } else {
            $migrator->migrateAll();
            echo "\nTo cleanup old files, run: php migrate.php --cleanup\n";
        }
        
    } catch (Exception $e) {
        echo "Migration failed: " . $e->getMessage() . "\n";
        exit(1);
    }
}
?>
