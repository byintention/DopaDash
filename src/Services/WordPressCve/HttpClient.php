<?php
namespace App\Services\WordPressCve;

use RuntimeException;

/**
 * Minimal cURL JSON transport with fixed timeouts and TLS verification.
 */
class HttpClient
{
    public function request(string $url, array $headers = [], int $timeout = 30): array
    {
        $ch = curl_init();
        if ($ch === false) {
            throw new RuntimeException('Unable to initialise HTTP client');
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => max(1, $timeout),
            CURLOPT_CONNECTTIMEOUT => min(10, max(1, $timeout)),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'DopaDash WordPress CVE Widget',
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $body = curl_exec($ch);
        if ($body === false) {
            $message = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('HTTP request failed: ' . $message);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => (string) $body,
        ];
    }
}
