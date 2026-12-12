<?php

declare(strict_types=1);

namespace TourerTravel\Partner;

final class Signer
{
    public static function stringToSign(string $method, string $path, string $query, string $timestamp, string $nonce, string $body): string
    {
        return implode("\n", [
            strtoupper($method),
            $path,
            $query,
            $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);
    }

    public static function signature(string $method, string $path, string $query, string $timestamp, string $nonce, string $body, string $apiSecret): string
    {
        return hash_hmac('sha256', self::stringToSign($method, $path, $query, $timestamp, $nonce, $body), $apiSecret);
    }

    /**
     * @return array<string,string>
     */
    public static function sign(
        string $method,
        string $path,
        string $body,
        string $apiKey,
        string $apiSecret,
        string $query = '',
        ?string $timestamp = null,
        ?string $nonce = null,
    ): array {
        $timestamp ??= (string) time();
        $nonce ??= bin2hex(random_bytes(16));

        return [
            'X-Partner-Key' => $apiKey,
            'X-Partner-Timestamp' => $timestamp,
            'X-Partner-Nonce' => $nonce,
            'X-Partner-Signature' => self::signature($method, $path, $query, $timestamp, $nonce, $body, $apiSecret),
        ];
    }
}
