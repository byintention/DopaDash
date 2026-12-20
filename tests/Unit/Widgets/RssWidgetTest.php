<?php

use App\Services\Widgets\RssWidget;
use PHPUnit\Framework\TestCase;

class RssWidgetTest extends TestCase {
    private string $cacheDir;
    private string $feedFile;

    protected function setUp(): void {
        require_once __DIR__ . '/../../../src/Services/WidgetInterface.php';
        require_once __DIR__ . '/../../../src/Services/Widgets/RssWidget.php';

        $this->cacheDir = dirname(__DIR__, 3) . '/src/cache/rss';
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }

        $this->feedFile = sys_get_temp_dir() . '/dopadash-rss-' . uniqid('', true) . '.xml';
        file_put_contents($this->feedFile, '<?xml version="1.0"?><rss version="2.0"><channel><title>Test</title><item><title>Live item</title><link>https://example.com/live</link><description>Fresh</description><pubDate>Mon, 01 Jan 2024 00:00:00 GMT</pubDate></item></channel></rss>');
    }

    protected function tearDown(): void {
        $url = 'file://' . $this->feedFile;
        $cacheFile = $this->cacheDir . '/' . md5($url) . '.json';
        if (is_file($cacheFile)) {
            unlink($cacheFile);
        }
        if (is_file($this->feedFile)) {
            unlink($this->feedFile);
        }
    }

    public function testForceRefreshBypassesCache(): void {
        $url = 'file://' . $this->feedFile;
        $cacheFile = $this->cacheDir . '/' . md5($url) . '.json';
        file_put_contents($cacheFile, json_encode([
            [
                'title' => 'Cached item',
                'link' => 'https://example.com/cached',
                'description' => 'Stale',
                'pubDate' => '1 day ago'
            ]
        ]));

        $widget = new RssWidget();
        $fetchFeed = new ReflectionMethod(RssWidget::class, 'fetchFeed');
        $fetchFeed->setAccessible(true);

        $cached = $fetchFeed->invoke($widget, $url, false);
        $this->assertSame('Cached item', $cached[0]['title']);

        $fresh = $fetchFeed->invoke($widget, $url, true);
        $this->assertSame('Live item', $fresh[0]['title']);
    }
}
