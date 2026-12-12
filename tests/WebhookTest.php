<?php

declare(strict_types=1);

namespace TourerTravel\Partner\Tests;

use PHPUnit\Framework\TestCase;
use TourerTravel\Partner\Webhook;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_ornek_0123456789';
    private const NOW = 1765540800;
    private const BODY = '{"event":"payment.success","order_token":"abc"}';

    private function headers(string $secret = self::SECRET, int $ts = self::NOW, string $eventId = 'a1b2c3d4e5f60718293a4b5c6d7e8f90'): array
    {
        return [
            'Content-Type' => 'application/json',
            'x-tourer-event-id' => $eventId,
            'X-Tourer-Timestamp' => (string) $ts,
            'X-Tourer-Signature' => 'sha256=' . hash_hmac('sha256', $eventId . '.' . $ts . '.' . self::BODY, $secret),
        ];
    }

    public function testValidSignature(): void
    {
        $this->assertTrue(Webhook::verify(self::BODY, $this->headers(), self::SECRET, 60, self::NOW));
    }

    public function testServerStyleKeys(): void
    {
        $h = [];
        foreach ($this->headers() as $k => $v) {
            $h['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $this->assertTrue(Webhook::verify(self::BODY, $h, self::SECRET, 60, self::NOW));
    }

    public function testWrongSecretFails(): void
    {
        $this->assertFalse(Webhook::verify(self::BODY, $this->headers('baska_anahtar'), self::SECRET, 60, self::NOW));
    }

    public function testTamperedBodyFails(): void
    {
        $this->assertFalse(Webhook::verify(self::BODY . ' ', $this->headers(), self::SECRET, 60, self::NOW));
    }

    public function testStaleTimestampFails(): void
    {
        $headers = $this->headers(self::SECRET, self::NOW - 61);
        $this->assertFalse(Webhook::verify(self::BODY, $headers, self::SECRET, 60, self::NOW));
        $this->assertTrue(Webhook::verify(self::BODY, $this->headers(self::SECRET, self::NOW - 60), self::SECRET, 60, self::NOW));
    }

    public function testPreviousSignatureAccepted(): void
    {
        $headers = $this->headers('eski_anahtar');
        $headers['X-Tourer-Signature-Previous'] = $headers['X-Tourer-Signature'];
        $headers['X-Tourer-Signature'] = 'sha256=' . str_repeat('0', 64);

        $this->assertTrue(Webhook::verify(self::BODY, $headers, 'eski_anahtar', 60, self::NOW));
    }

    public function testMissingHeadersFail(): void
    {
        $this->assertFalse(Webhook::verify(self::BODY, [], self::SECRET, 60, self::NOW));
        $h = $this->headers();
        unset($h['X-Tourer-Signature']);
        $this->assertFalse(Webhook::verify(self::BODY, $h, self::SECRET, 60, self::NOW));
    }

    public function testEmptySecretFails(): void
    {
        $this->assertFalse(Webhook::verify(self::BODY, $this->headers(''), '', 60, self::NOW));
    }
}
