<?php

declare(strict_types=1);

namespace TourerTravel\Partner;

final class Webhook
{
    /**
     * @param array<string,string|null> $headers Header map, case-insensitive. $_SERVER style keys (HTTP_X_TOURER_*) are accepted too.
     */
    public static function verify(string $payload, array $headers, string $secret, int $tolerance = 60, ?int $now = null): bool
    {
        $eventId = self::header($headers, 'X-Tourer-Event-Id');
        $timestamp = self::header($headers, 'X-Tourer-Timestamp');
        if ($secret === '' || $eventId === '' || !ctype_digit($timestamp)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $timestamp) > $tolerance) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $eventId . '.' . $timestamp . '.' . $payload, $secret);
        foreach (['X-Tourer-Signature', 'X-Tourer-Signature-Previous'] as $name) {
            $given = self::header($headers, $name);
            if ($given !== '' && hash_equals($expected, $given)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string,string|null> $headers
     */
    private static function header(array $headers, string $name): string
    {
        $wanted = [strtolower($name), 'http_' . str_replace('-', '_', strtolower($name))];
        foreach ($headers as $key => $value) {
            if (in_array(strtolower((string) $key), $wanted, true)) {
                return trim((string) $value);
            }
        }

        return '';
    }
}
