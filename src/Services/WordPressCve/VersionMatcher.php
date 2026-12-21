<?php
namespace App\Services\WordPressCve;

/**
 * Compares plugin versions using the same rules as the Hermes WP vulnerability watcher.
 */
class VersionMatcher
{
    public static function versionKey(string $version): array
    {
        $parts = [];
        $normalized = str_replace(['-', '_'], '.', $version);

        foreach (explode('.', $normalized) as $chunk) {
            $number = '';
            $length = strlen($chunk);

            for ($i = 0; $i < $length; $i++) {
                $character = $chunk[$i];
                if ($character >= '0' && $character <= '9') {
                    $number .= $character;
                    continue;
                }
                break;
            }

            $parts[] = $number === '' ? 0 : (int) $number;
        }

        while (count($parts) < 5) {
            $parts[] = 0;
        }

        return $parts;
    }

    public static function satisfies(string $version, string $bound, string $operator = 'lt'): bool
    {
        if ($version === '' || $bound === '') {
            return true;
        }

        $left = self::versionKey($version);
        $right = self::versionKey($bound);

        return match ($operator) {
            'le' => $left <= $right,
            'eq' => $left == $right,
            'ne' => $left != $right,
            'gt' => $left > $right,
            'ge' => $left >= $right,
            default => $left < $right,
        };
    }

    public static function affected(string $version, array $operator): bool
    {
        if ($version === '') {
            return false;
        }

        $maxVersion = (string) ($operator['max_version'] ?? '');
        $maxOperator = self::operator($operator, 'max_operator', 'lt');
        if (!self::satisfies($version, $maxVersion, $maxOperator)) {
            return false;
        }

        $minVersion = (string) ($operator['min_version'] ?? '');
        $minOperator = self::operator($operator, 'min_operator', 'gt');

        return self::satisfies($version, $minVersion, $minOperator);
    }

    public static function fixHint(array $operator): string
    {
        if ((string) ($operator['unfixed'] ?? '') === '1') {
            return 'no fix available';
        }

        $maxVersion = (string) ($operator['max_version'] ?? '');
        if ($maxVersion !== '') {
            if (self::operator($operator, 'max_operator', 'lt') === 'lt') {
                return 'update to ' . $maxVersion . ' or newer';
            }
            return 'update above ' . $maxVersion;
        }

        if ((string) ($operator['min_version'] ?? '') !== '') {
            return 'version range flagged, no fixed release listed';
        }

        return 'no fixed version known';
    }

    private static function operator(array $operator, string $key, string $default): string
    {
        $value = strtolower(trim((string) ($operator[$key] ?? '')));

        return $value === '' ? $default : $value;
    }
}
