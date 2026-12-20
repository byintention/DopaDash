<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;

class RssWidget implements WidgetInterface {
    private $db;
    private $cacheDir;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
        $this->cacheDir = __DIR__ . '/../../cache/rss';
        
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }

    public function getName(): string {
        return 'widget-rss';
    }
    
    public function getDisplayName(): string {
        return 'RSS Feeds';
    }

    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        $settings = [
            'feeds' => [],
            'limit' => 10
        ];
        
        if ($userId) {
            $data = $this->db->getWidgetData($userId, $this->getName(), 'settings.json');
            if ($data) {
                $decoded = json_decode($data, true);
                if (is_array($decoded)) {
                    $settings = array_merge($settings, $decoded);
                }
            }
        }
        
        $forceRefresh = isset($_GET['refresh']) && $_GET['refresh'] === 'true';
        $items = $this->fetchAllFeeds($settings['feeds'], $settings['limit'], $forceRefresh);
        
        return [
            'feeds' => $settings['feeds'],
            'limit' => $settings['limit'],
            'items' => $items,
            'widget_info' => [
                'name' => 'RSS Feed',
                'description' => 'Stay updated with your favorite RSS feeds',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M12.75 19.5v-.75a7.5 7.5 0 0 0-7.5-7.5H4.5m0-6.75h.75c7.87 0 14.25 6.38 14.25 14.25v.75M6 18.75a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z"/></svg>'
            ]
        ];
    }
    
    private function fetchAllFeeds(array $feedUrls, int $limit, bool $forceRefresh = false): array {
        $allItems = [];
        
        foreach ($feedUrls as $feedUrl) {
            try {
                $items = $this->fetchFeed($feedUrl, $forceRefresh);
                $allItems = array_merge($allItems, $items);
            } catch (\Exception $e) {
                error_log("Failed to fetch RSS feed {$feedUrl}: " . $e->getMessage());
            }
        }
        
        // Sort by date (newest first)
        usort($allItems, function($a, $b) {
            return strtotime($b['pubDate']) - strtotime($a['pubDate']);
        });
        
        return array_slice($allItems, 0, $limit);
    }
    
    private function fetchFeed(string $url, bool $forceRefresh = false): array {
        $cacheFile = $this->cacheDir . '/' . md5($url) . '.json';
        $cacheTTL = 600; // 10 minutes
        
        // Check cache
        if (!$forceRefresh && file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTTL) {
            $cached = file_get_contents($cacheFile);
            return json_decode($cached, true) ?: [];
        }
        
        // Fetch feed
        $context = stream_context_create([
            'http' => [
                'timeout' => 5,
                'user_agent' => 'Mozilla/5.0'
            ]
        ]);
        
        $xml = @file_get_contents($url, false, $context);
        if ($xml === false) {
            throw new \Exception("Failed to fetch feed");
        }
        
        $items = $this->parseFeed($xml);
        
        // Cache the results
        file_put_contents($cacheFile, json_encode($items));
        
        return $items;
    }
    
    private function parseFeed(string $xml): array {
        $items = [];
        
        libxml_use_internal_errors(true);
        $feed = simplexml_load_string($xml);
        
        if ($feed === false) {
            return [];
        }
        
        // Try RSS 2.0 format
        if (isset($feed->channel->item)) {
            foreach ($feed->channel->item as $item) {
                $items[] = [
                    'title' => (string)$item->title,
                    'link' => (string)$item->link,
                    'description' => $this->truncateHtml((string)$item->description, 200),
                    'pubDate' => $this->formatDate((string)$item->pubDate)
                ];
            }
        }
        // Try Atom format
        elseif (isset($feed->entry)) {
            foreach ($feed->entry as $entry) {
                $link = '';
                if (isset($entry->link['href'])) {
                    $link = (string)$entry->link['href'];
                } elseif (isset($entry->link)) {
                    $link = (string)$entry->link;
                }
                
                $items[] = [
                    'title' => (string)$entry->title,
                    'link' => $link,
                    'description' => $this->truncateHtml((string)($entry->summary ?? $entry->content), 200),
                    'pubDate' => $this->formatDate((string)($entry->published ?? $entry->updated))
                ];
            }
        }
        
        return $items;
    }
    
    private function truncateHtml(string $html, int $length): string {
        $text = strip_tags($html);
        if (strlen($text) > $length) {
            return substr($text, 0, $length) . '...';
        }
        return $text;
    }
    
    private function formatDate(string $date): string {
        if (empty($date)) {
            return '';
        }
        
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return $date;
        }
        
        $now = time();
        $diff = $now - $timestamp;
        
        if ($diff < 3600) {
            $mins = floor($diff / 60);
            return $mins . ' min' . ($mins != 1 ? 's' : '') . ' ago';
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return $hours . ' hour' . ($hours != 1 ? 's' : '') . ' ago';
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return $days . ' day' . ($days != 1 ? 's' : '') . ' ago';
        } else {
            return date('M j, Y', $timestamp);
        }
    }
}
