<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;
use ICal\ICal;

class IcalWidget implements WidgetInterface {
    private $db;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
    }

    public function getName(): string {
        return 'widget-ical';
    }
    
    public function getDisplayName(): string {
        return 'Calendar';
    }

    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        $feeds = [];
        $events = [];
        
        if ($userId) {
            $data = $this->db->getWidgetData($userId, $this->getName(), 'settings.json');
            if ($data) {
                $decoded = json_decode($data, true);
                if (is_array($decoded)) {
                    $feeds = $decoded;
                }
            }
        }
        
        // Fetch and parse events from all feeds
        foreach ($feeds as $feed) {
            if (empty($feed['url'])) continue;
            
            try {
                $url = $feed['url'];
                if (strpos($url, 'webcal://') === 0) {
                    $url = 'https://' . substr($url, 9);
                }
                
                $ical = new ICal($url, [
                    'defaultSpan' => 2,
                    'defaultTimeZone' => date_default_timezone_get(),
                ]);
                
                $todayEvents = $this->getTodayEvents($ical);
                $events = array_merge($events, $todayEvents);
                
                // Limit total events to prevent memory issues
                if (count($events) > 50) {
                    break;
                }
            } catch (\Exception $e) {
                error_log("Failed to fetch iCal feed {$feed['url']}: " . $e->getMessage());
                continue;
            }
        }
        
        // Sort events by start time
        usort($events, function($a, $b) {
            return strtotime($a['dtstart']) - strtotime($b['dtstart']);
        });
        
        return [
            'feeds' => $feeds,
            'events' => $events,
            'widget_info' => [
                'name' => 'iCal Events',
                'description' => 'Display events from iCal calendar feeds',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>'
            ]
        ];
    }
    
    private function getTodayEvents($ical): array {
        $events = [];
        $now = new \DateTime('now');
        $today = $now->format('Y-m-d');
        
        foreach ($ical->events() as $event) {
            $dtstart = $event->dtstart;
            $dtend = $event->dtend;
            
            if (empty($dtstart)) continue;
            
            try {
                // Check if it's an all-day event (VALUE=DATE format)
                $isAllDay = !strpos($dtstart, 'T');
                
                if ($isAllDay) {
                    // For all-day events, just compare dates
                    $eventDate = substr($dtstart, 0, 8); // YYYYMMDD
                    $todayDate = $now->format('Ymd');
                    
                    if ($eventDate === $todayDate) {
                        $events[] = [
                            'summary' => $event->summary ?? 'Untitled Event',
                            'dtstart' => $dtstart,
                            'dtend' => $dtend ?? $dtstart,
                            'description' => $event->description ?? '',
                            'location' => $event->location ?? '',
                            'allDay' => true,
                        ];
                    }
                } else {
                    // For timed events, parse with timezone
                    $startDate = new \DateTime($dtstart);
                    $endDate = !empty($dtend) ? new \DateTime($dtend) : $startDate;
                    
                    // Check if event is today or currently happening
                    $eventDate = $startDate->format('Y-m-d');
                    $isToday = ($eventDate === $today);
                    $isCurrentlyHappening = ($startDate <= $now && $endDate >= $now);
                    
                    if ($isToday || $isCurrentlyHappening) {
                        $events[] = [
                            'summary' => $event->summary ?? 'Untitled Event',
                            'dtstart' => $startDate->format('c'),
                            'dtend' => $endDate->format('c'),
                            'description' => $event->description ?? '',
                            'location' => $event->location ?? '',
                            'allDay' => false,
                        ];
                    }
                }
            } catch (\Exception $e) {
                // Skip events that can't be parsed
                continue;
            }
        }
        
        return $events;
    }
}
