<?php
/**
 * Guards against debug file logging and console.debug returning to production code.
 */

use PHPUnit\Framework\TestCase;

class NoDebugLoggingTest extends TestCase {
    public function testPhpSourcesContainNoInlineDebugLogging(): void {
        $src = dirname(__DIR__, 2) . '/src';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src));

        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '/debugLog\s*\(|\$debugLogPath|#region agent log|\.cursor\/debug\.log/',
                $contents,
                'Debug logging found in ' . $file->getPathname()
            );
        }
    }

    public function testFrontendContainsNoConsoleDebug(): void {
        $root = dirname(__DIR__, 2) . '/resources/js';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if (!$file->isFile() || !in_array($file->getExtension(), ['js', 'vue'], true)) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '/console\.debug\s*\(/',
                $contents,
                'console.debug found in ' . $file->getPathname()
            );
        }
    }
}
