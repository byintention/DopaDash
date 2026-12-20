<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;

class HabitsWidget implements WidgetInterface {
    private $db;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
    }
    
    public function getName(): string {
        return 'widget-habits';
    }
    
    public function getDisplayName(): string {
        return 'Habits';
    }
    
    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return ['habits' => []];
        }
        
        try {
            // Get habits data from widget storage
            $data = $this->db->getWidgetData($userId, $this->getName(), 'settings.json');
            $habits = $data ? json_decode($data, true) : [];
            
            return [
                'habits' => is_array($habits) ? $habits : [],
                'widget_info' => [
                    'name' => 'Habits',
                    'description' => 'Track daily habits and routines',
                    'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>'
                ]
            ];
        } catch (Exception $e) {
            return [
                'habits' => [],
                'error' => 'Failed to load habits'
            ];
        }
    }
}
