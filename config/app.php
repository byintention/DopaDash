<?php
/**
 * App Configuration
 * General app settings (e.g., base URL, secret key)
 */

$envValue = function (string $key): ?string {
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    $value = getenv($key);
    return $value === false ? null : $value;
};

$debugValue = $envValue('APP_DEBUG');
$debug = $debugValue !== false ? filter_var($debugValue, FILTER_VALIDATE_BOOLEAN) : true;
$sessionLifetime = $envValue('SESSION_LIFETIME');
$sessionLifetime = is_numeric($sessionLifetime) ? (int) $sessionLifetime : 7200;

return [
    'base_url' => $envValue('APP_URL') ?: 'http://localhost:8000',
    'secret_key' => $envValue('APP_SECRET_KEY') ?: '',
    'session_lifetime' => $sessionLifetime,
    'debug' => $debug,
    'timezone' => $envValue('APP_TIMEZONE') ?: 'UTC',
    
    // Security settings
    'security' => [
        'csrf_token_lifetime' => 3600,
        'max_login_attempts' => 5,
        'lockout_duration' => 900
    ],
    
    // OAuth settings
    'oauth' => [
        'basecamp' => [
            'client_id' => $envValue('BASECAMP_CLIENT_ID') ?: '',
            'client_secret' => $envValue('BASECAMP_CLIENT_SECRET') ?: '',
            'redirect_uri' => $envValue('BASECAMP_REDIRECT_URI') ?: 'https://dash.byintention.co/oauth/basecamp/callback',
            'authorization_url' => 'https://launchpad.37signals.com/authorization/new',
            'token_url' => 'https://launchpad.37signals.com/authorization/token',
            'api_url' => 'https://3.basecampapi.com'
        ]
    ],

    // WordPress CVE widget (server-side credentials only)
    'wordpress_cve' => [
        'mainwp_url' => (string) ($envValue('MAINWP_URL') ?: ''),
        'mainwp_api_key' => (string) ($envValue('MAINWP_API_KEY') ?: ''),
        'cache_dir' => dirname(__DIR__) . '/storage/cache/wp-vulns',
        'plugin_cache_ttl' => 86400
    ]
];
