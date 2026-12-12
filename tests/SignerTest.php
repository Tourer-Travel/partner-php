<?php

declare(strict_types=1);

namespace TourerTravel\Partner\Tests;

use PHPUnit\Framework\TestCase;
use TourerTravel\Partner\Signer;

final class SignerTest extends TestCase
{
    private const KEY = 'pk_test_ORNEK';
    private const SECRET = 'ornek_gizli_anahtar_0123456789abcdef';
    private const TS = '1765540800';
    private const NONCE = '3f1c9a0e7b2d4c5a8e6f1b0d2c3a4e5f';

    public function testVectorOnePostWithBody(): void
    {
        $body = '{"from_lat":36.8987,"from_lng":30.8005,"to_lat":36.86,"to_lng":31.05,"date":"2027-05-15","time":"14:00","passengers":3,"currency":"EUR"}';

        $this->assertSame(
            "POST\n/api/partner/v1/search\n\n1765540800\n" . self::NONCE . "\nd5c014a656640f5023ee1efcc5e728d3a7776ffc3907d4e11658f0cf5985f9d4",
            Signer::stringToSign('POST', '/api/partner/v1/search', '', self::TS, self::NONCE, $body)
        );

        $headers = Signer::sign('POST', '/api/partner/v1/search', $body, self::KEY, self::SECRET, '', self::TS, self::NONCE);

        $this->assertSame('f66c2e48688450c49071b9919a9ebf364c3ba5598e5d7aeda5e9a9bcf6ca64d9', $headers['X-Partner-Signature']);
        $this->assertSame(self::KEY, $headers['X-Partner-Key']);
        $this->assertSame(self::TS, $headers['X-Partner-Timestamp']);
        $this->assertSame(self::NONCE, $headers['X-Partner-Nonce']);
    }

    public function testVectorTwoGetWithQuery(): void
    {
        $query = 'token=3f9a1c07d5b84e62a0c91b7e4d2f8a56c1e03b9d7a48f625e0b1c9d3a7f40e82';

        $headers = Signer::sign('get', '/api/partner/v1/order_status', '', self::KEY, self::SECRET, $query, self::TS, self::NONCE);

        $this->assertSame('bf580471c58c33be329534e884cf7dfc0ce6f7eed543ebbe5593bb900aa376a6', $headers['X-Partner-Signature']);
    }

    public function testGeneratedTimestampAndNonce(): void
    {
        $a = Signer::sign('GET', '/p', '', self::KEY, self::SECRET);
        $b = Signer::sign('GET', '/p', '', self::KEY, self::SECRET);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $a['X-Partner-Nonce']);
        $this->assertNotSame($a['X-Partner-Nonce'], $b['X-Partner-Nonce']);
        $this->assertEqualsWithDelta(time(), (int) $a['X-Partner-Timestamp'], 5);
    }
}
