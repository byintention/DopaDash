<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;

class QuoteWidget implements WidgetInterface {
    private $db;
    private $defaultQuotes = [
        ["quote" => "The only way to do great work is to love what you do.", "author" => "Steve Jobs"],
        ["quote" => "Innovation distinguishes between a leader and a follower.", "author" => "Steve Jobs"],
        ["quote" => "Life is 10% what happens to you and 90% how you react to it.", "author" => "Charles R. Swindoll"],
        ["quote" => "The future belongs to those who believe in the beauty of their dreams.", "author" => "Eleanor Roosevelt"],
        ["quote" => "It is during our darkest moments that we must focus to see the light.", "author" => "Aristotle"]
    ];
    
    public function __construct() {
        global $dashboardDB;
        $this->db = $dashboardDB;
    }
    
    public function getName(): string {
        return 'widget-quote';
    }
    
    public function getDisplayName(): string {
        return 'Daily Quote';
    }
    
    public function getData(): array {
        $userId = $_SESSION['user_id'] ?? null;
        $quotes = $this->defaultQuotes;
        
        if ($userId) {
            // Try to load user's custom quotes from database
            $data = $this->db->getWidgetData($userId, $this->getName(), 'settings.json');
            if ($data) {
                $customQuotes = json_decode($data, true);
                if (is_array($customQuotes) && !empty($customQuotes)) {
                    $quotes = $customQuotes;
                }
            }
        }
        
        // Get last shown quote to avoid repeats
        $lastQuote = null;
        if ($userId) {
            $lastData = $this->db->getWidgetData($userId, $this->getName(), 'last_quote.json');
            if ($lastData) {
                $lastQuote = json_decode($lastData, true);
            }
        }
        
        // Select a different quote than the last one
        $availableQuotes = $quotes;
        if ($lastQuote && count($quotes) > 1) {
            $availableQuotes = array_filter($quotes, function($q) use ($lastQuote) {
                $quoteText = $q['quote'] ?? $q;
                $lastQuoteText = $lastQuote['quote'] ?? $lastQuote;
                return $quoteText !== $lastQuoteText;
            });
            // If filtering removed all quotes, use original array
            if (empty($availableQuotes)) {
                $availableQuotes = $quotes;
            }
        }
        
        $randomQuote = $availableQuotes[array_rand($availableQuotes)];
        
        // Save this quote as the last shown
        if ($userId) {
            $this->db->setWidgetData($userId, $this->getName(), 'last_quote.json', json_encode($randomQuote));
        }
        
        return [
            'quote' => $randomQuote['quote'] ?? $randomQuote,
            'author' => $randomQuote['author'] ?? '',
            'quotes' => $quotes,
            'widget_info' => [
                'name' => 'Daily Quote',
                'description' => 'Inspirational quotes to motivate your day',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z"/></svg>'
            ]
        ];
    }
}
