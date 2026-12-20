<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;

class ServerStatusWidget implements WidgetInterface {
    private $db;
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
    }
    
    public function getName(): string {
        return 'widget-serverstatus';
    }
    
    public function getDisplayName(): string {
        return 'Server Status';
    }
    
    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        $sites = [];
        
        if ($userId) {
            // Load sites from database
            $data = $this->db->getWidgetData($userId, $this->getName(), 'settings.json');
            if ($data) {
                $decoded = json_decode($data, true);
                if (is_array($decoded)) {
                    // Handle both { sites: [...] } and plain [...] formats
                    $sites = isset($decoded['sites']) && is_array($decoded['sites']) 
                        ? $decoded['sites'] 
                        : $decoded;
                }
            }
        }
        
        $sitesWithStatus = [];
        foreach ($sites as $site) {
            if (!is_array($site)) {
                continue;
            }

            $rawUrl = trim((string) ($site['url'] ?? ''));
            $normalizedUrl = $this->normalizeUrl($rawUrl);

            $statusData = [
                'status' => 'Unknown',
                'responseTime' => null
            ];

            if ($normalizedUrl) {
                $statusData = $this->checkSiteStatus($normalizedUrl);
            }

            $sitesWithStatus[] = [
                'id' => $site['id'] ?? null,
                'name' => trim((string) ($site['name'] ?? '')),
                'url' => $rawUrl,
                'status' => $statusData['status'] ?? 'Unknown',
                'responseTime' => $statusData['responseTime'] ?? null
            ];
        }

        return [
            'sites' => $sitesWithStatus,
            'widget_info' => [
                'name' => 'Server Status',
                'description' => 'Monitor website uptime and response times',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 14.25h13.5m-13.5 0a3 3 0 0 1-3-3m3 3a3 3 0 1 0 0 6h13.5a3 3 0 1 0 0-6m-16.5-3a3 3 0 0 1 3-3h13.5a3 3 0 0 1 3 3m-19.5 0a4.5 4.5 0 0 1 .9-2.7L5.737 5.1a3.375 3.375 0 0 1 2.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 0 1 .9 2.7m0 0a3 3 0 0 1-3 3m0 3h.008v.008h-.008v-.008Zm0-6h.008v.008h-.008v-.008Zm-3 6h.008v.008h-.008v-.008Zm0-6h.008v.008h-.008v-.008Z"/></svg>'
            ]
        ];
    }

    private function normalizeUrl(string $url): ?string {
        if ($url === '') {
            return null;
        }

        $candidate = $url;
        if (!preg_match('#^https?://#i', $candidate)) {
            $candidate = 'https://' . $candidate;
        }

        if (!filter_var($candidate, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($candidate);
        if (!is_array($parts) || empty($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $candidate;
    }

    protected function checkSiteStatus(string $url): array {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT => 'Dashboard ServerStatus Widget'
        ]);

        $result = curl_exec($ch);
        $errorNo = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $totalTime = (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        curl_close($ch);

        if ($result === false || $errorNo !== 0) {
            return [
                'status' => 'Down',
                'responseTime' => null
            ];
        }

        $responseTime = $totalTime > 0 ? (int) round($totalTime * 1000) : null;
        $status = ($httpCode >= 200 && $httpCode < 400) ? 'Up' : 'Down';

        return [
            'status' => $status,
            'responseTime' => $responseTime
        ];
    }
}
