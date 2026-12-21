<?php
namespace App\Services\WordPressCve;

/**
 * Joins installed plugin versions with vulnerability records.
 */
class ReportBuilder
{
    public function build(array $sites, array $vulnerabilitiesBySlug): array
    {
        $installed = [];

        foreach ($sites as $site) {
            if (!is_array($site) || !is_array($site['plugins'] ?? null)) {
                continue;
            }

            foreach ($site['plugins'] as $slug => $meta) {
                if (!is_string($slug) || !is_array($meta)) {
                    continue;
                }
                $installed[$slug][] = [$site, $meta];
            }
        }

        $slugs = array_keys($installed);
        sort($slugs);
        $exposures = [];

        foreach ($slugs as $slug) {
            $vulnerabilities = $vulnerabilitiesBySlug[$slug] ?? [];
            if (!is_array($vulnerabilities)) {
                continue;
            }

            foreach ($vulnerabilities as $vulnerability) {
                if (!is_array($vulnerability)) {
                    continue;
                }

                $operator = is_array($vulnerability['operator'] ?? null) ? $vulnerability['operator'] : [];
                $hits = [];

                foreach ($installed[$slug] as [$site, $meta]) {
                    $version = (string) ($meta['version'] ?? '');
                    if (!VersionMatcher::affected($version, $operator)) {
                        continue;
                    }

                    $name = trim((string) ($site['name'] ?? ''));
                    if ($name === '') {
                        $name = trim((string) ($site['url'] ?? ''));
                    }

                    $hits[] = [
                        'site_id' => (string) ($site['id'] ?? ''),
                        'name' => $name,
                        'url' => (string) ($site['url'] ?? ''),
                        'version' => $version,
                        'active' => (bool) (int) ($meta['active'] ?? 0),
                    ];
                }

                if ($hits === []) {
                    continue;
                }

                usort($hits, static function (array $left, array $right): int {
                    return strcmp($left['name'], $right['name'])
                        ?: strcmp($left['version'], $right['version'])
                        ?: ($left['active'] <=> $right['active']);
                });

                $score = VulnerabilityNormalizer::score($vulnerability);
                $exposures[] = [
                    'slug' => $slug,
                    'uuid' => (string) ($vulnerability['uuid'] ?? ''),
                    'title' => VulnerabilityNormalizer::cleanTitle($vulnerability),
                    'score' => $score,
                    'severity' => VulnerabilityNormalizer::severity($vulnerability),
                    'cve' => VulnerabilityNormalizer::pickCve($vulnerability),
                    'date' => VulnerabilityNormalizer::newestDate($vulnerability),
                    'fix' => VersionMatcher::fixHint($operator),
                    'hits' => $hits,
                ];
            }
        }

        usort($exposures, static function (array $left, array $right): int {
            if ($left['score'] != $right['score']) {
                return $right['score'] <=> $left['score'];
            }

            return count($right['hits']) <=> count($left['hits']);
        });

        return $exposures;
    }
}
