<?php
namespace App\Services\WordPressCve;

use JsonException;
use RuntimeException;

/**
 * File-backed cache for the WordPress CVE sync job.
 *
 * The web widget only reads the report and state files. The CLI job owns writes.
 */
class CacheStore
{
    private string $baseDir;
    /** @var resource|null */
    private $lockHandle = null;

    public function __construct(string $baseDir)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
    }

    public function getBaseDir(): string
    {
        return $this->baseDir;
    }

    public function readReport(): ?array
    {
        $report = $this->readJson($this->path('report.json'), null);
        return is_array($report) ? $report : null;
    }

    public function writeReport(array $report): void
    {
        $this->writeJson($this->path('report.json'), $report);
    }

    public function readState(): array
    {
        $state = $this->readJson($this->path('state.json'), []);
        return is_array($state) ? $state : [];
    }

    public function writeState(array $state): void
    {
        $this->writeJson($this->path('state.json'), $state);
    }

    public function readInventory(): ?array
    {
        $inventory = $this->readJson($this->path('inventory.json'), null);
        return is_array($inventory) ? $inventory : null;
    }

    public function writeInventory(array $inventory): void
    {
        $this->writeJson($this->path('inventory.json'), $inventory);
    }

    public function readPluginCache(string $slug): ?array
    {
        $cached = $this->readJson($this->pluginPath($slug), null);
        return is_array($cached) ? $cached : null;
    }

    public function writePluginCache(string $slug, array $payload): void
    {
        $pluginsDir = $this->baseDir . '/plugins';
        $this->ensureDirectory($pluginsDir);
        $this->writeJson($this->pluginPath($slug), $payload);
    }

    public function acquireLock(): bool
    {
        $this->ensureDirectory($this->baseDir);
        $handle = fopen($this->baseDir . '/refresh.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Unable to open the WordPress CVE refresh lock');
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return false;
        }

        $this->lockHandle = $handle;
        return true;
    }

    public function releaseLock(): void
    {
        if (is_resource($this->lockHandle)) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
        }
        $this->lockHandle = null;
    }

    public function __destruct()
    {
        $this->releaseLock();
    }

    private function path(string $name): string
    {
        if (preg_match('/^[a-z0-9._-]+$/i', $name) !== 1) {
            throw new RuntimeException('Invalid cache file name');
        }

        return $this->baseDir . '/' . $name;
    }

    private function pluginPath(string $slug): string
    {
        return $this->baseDir . '/plugins/' . hash('sha256', $slug) . '.json';
    }

    private function readJson(string $path, mixed $default): mixed
    {
        if (!is_file($path)) {
            return $default;
        }

        $contents = @file_get_contents($path);
        if ($contents === false || $contents === '') {
            return $default;
        }

        try {
            return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $default;
        }
    }

    private function writeJson(string $path, array $data): void
    {
        $directory = dirname($path);
        $this->ensureDirectory($directory);

        try {
            $json = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        } catch (JsonException $e) {
            throw new RuntimeException('Unable to encode WordPress CVE cache data', 0, $e);
        }

        $temporary = tempnam($directory, '.tmp-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create a temporary WordPress CVE cache file');
        }

        if (@file_put_contents($temporary, $json, LOCK_EX) === false) {
            @unlink($temporary);
            throw new RuntimeException('Unable to write WordPress CVE cache data');
        }

        @chmod($temporary, 0644);
        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Unable to replace WordPress CVE cache file');
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create WordPress CVE cache directory');
        }

        @chmod($directory, 0755);
    }
}
