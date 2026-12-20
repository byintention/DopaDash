<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;

class GoalsWidget implements WidgetInterface {
    private $db;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
    }
    
    public function getName(): string {
        return 'widget-goals';
    }
    
    public function getDisplayName(): string {
        return 'Goals';
    }
    
    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return ['goals' => []];
        }
        
        try {
            // Get goals data from widget storage
            $data = $this->db->getWidgetData($userId, $this->getName(), 'settings.json');
            if (!$data) {
                $data = $this->db->getWidgetData($userId, 'goals', 'settings.json');
            }

            $goals = $data ? json_decode($data, true) : [];
            if (is_array($goals) && isset($goals['goals']) && is_array($goals['goals'])) {
                $goals = $goals['goals'];
            }
            
            return [
                'goals' => is_array($goals) ? $goals : [],
                'widget_info' => [
                    'name' => 'Goals',
                    'description' => 'Track your personal goals and tasks',
                    'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 21 21"><g fill="none" fill-rule="evenodd" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="10.5" cy="10.5" r="8"/><circle cx="10.5" cy="10.5" r="2"/><circle cx="10.5" cy="10.5" r="5"/></g></svg>'
                ]
            ];
        } catch (Exception $e) {
            return [
                'goals' => [],
                'error' => 'Failed to load goals'
            ];
        }
    }
}
