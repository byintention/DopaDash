<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;

class TimeTrackingWidget implements WidgetInterface {
    private $db;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
    }
    
    public function getName(): string {
        return 'widget-timetracking';
    }
    
    public function getDisplayName(): string {
        return 'Time Tracking';
    }
    
    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return ['entries' => [], 'total_today' => 0];
        }
        
        try {
            // Load recent entries from last 5 weeks (35 days)
            $recentDays = 35;
            $entries = [];
            
            for ($i = 0; $i < $recentDays; $i++) {
                $date = new \DateTime();
                $date->modify("-{$i} days");
                $path = $date->format('Y/m/d') . '/entries.json';
                
                $data = $this->db->getWidgetData($userId, $this->getName(), $path);
                if ($data) {
                    $dayEntries = json_decode($data, true);
                    if (is_array($dayEntries)) {
                        $entries = array_merge($entries, $dayEntries);
                    }
                }
            }
            
            // Calculate today's total
            $today = date('Y-m-d');
            $totalToday = 0;
            
            foreach ($entries as $entry) {
                if (isset($entry['created_at'])) {
                    $entryDate = substr($entry['created_at'], 0, 10);
                    if ($entryDate === $today && isset($entry['durationSeconds'])) {
                        $totalToday += floatval($entry['durationSeconds']) / 3600;
                    }
                }
            }
            
            // Sort by date descending
            usort($entries, function($a, $b) {
                return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
            });
            
            return [
                'entries' => $entries,
                'total_today' => round($totalToday, 2),
                'widget_info' => [
                    'name' => 'Time Tracking',
                    'description' => 'Track time spent on tasks and projects',
                    'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>'
                ]
            ];
        } catch (\Exception $e) {
            return [
                'entries' => [],
                'total_today' => 0,
                'error' => 'Failed to load time entries'
            ];
        }
    }
}
