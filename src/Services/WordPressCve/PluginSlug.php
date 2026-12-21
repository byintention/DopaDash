<?php
namespace App\Services\WordPressCve;

/**
 * Normalises and validates WordPress plugin directory slugs.
 */
class PluginSlug
{
    public static function normalize(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }

        $slug = strtolower(explode('/', trim($raw))[0]);
        if ($slug === '' || strlen($slug) > 200) {
            return null;
        }

        if (str_contains($slug, '..')) {
            return null;
        }

        return preg_match('/^[a-z0-9][a-z0-9._-]*$/', $slug) === 1 ? $slug : null;
    }
}
