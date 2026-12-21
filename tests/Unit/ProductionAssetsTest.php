<?php
/**
 * Verifies the production Vite build matches what the dashboard template loads.
 */

use PHPUnit\Framework\TestCase;

class ProductionAssetsTest extends TestCase {
    public function testManifestEntryAndFilesExist(): void {
        $root = dirname(__DIR__, 2);
        $manifestPath = $root . '/public/assets/.vite/manifest.json';
        $this->assertFileExists($manifestPath, 'Run `npm run build` before testing production assets.');

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $entry = $manifest['js/main.js'] ?? $manifest['resources/js/main.js'] ?? null;
        $this->assertIsArray($entry, 'Manifest has no main entry matching the dashboard template lookup.');

        $this->assertFileExists($root . '/public/assets/' . $entry['file']);
        foreach ($entry['css'] ?? [] as $cssFile) {
            $this->assertFileExists($root . '/public/assets/' . $cssFile);
        }
    }

    public function testBuiltBundleDoesNotContainConsoleDebug(): void {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode(file_get_contents($root . '/public/assets/.vite/manifest.json'), true);
        $entry = $manifest['js/main.js'] ?? $manifest['resources/js/main.js'] ?? null;
        $this->assertIsArray($entry);

        $bundle = file_get_contents($root . '/public/assets/' . $entry['file']);
        $this->assertStringNotContainsString('console.debug', $bundle);
    }

    public function testPicoColorUtilitiesAreBundledLocally(): void {
        $root = dirname(__DIR__, 2);
        $this->assertFileExists($root . '/resources/css/pico.colors.min.css');
        $this->assertStringContainsString(
            "import '../css/pico.colors.min.css'",
            file_get_contents($root . '/resources/js/main.js')
        );

        $manifest = json_decode(file_get_contents($root . '/public/assets/.vite/manifest.json'), true);
        $entry = $manifest['js/main.js'] ?? $manifest['resources/js/main.js'] ?? null;
        $this->assertIsArray($entry);
        $css = '';
        foreach ($entry['css'] ?? [] as $cssFile) {
            $css .= file_get_contents($root . '/public/assets/' . $cssFile);
        }
        $this->assertStringContainsString('.pico-background-red-600', $css);
        $this->assertStringContainsString('--pico-color-indigo-500', $css);

        $template = file_get_contents($root . '/templates/dashboard.php');
        $this->assertStringNotContainsString('pico@2/css/pico.colors.min.css', $template);
    }
}
