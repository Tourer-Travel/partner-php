<?php

declare(strict_types=1);

namespace TourerTravel\Partner\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TourerTravel\Partner\ApiException;
use TourerTravel\Partner\Client;
use TourerTravel\Partner\Signer;
use TourerTravel\Partner\TransportException;

final class ClientTest extends TestCase
{
    private const KEY = 'pk_test_ORNEK';
    private const SECRET = 'ornek_gizli_anahtar_0123456789abcdef';

    /** @var list<int> */
    private array $sleeps = [];

    private function client(FakeTransport $transport, array $options = []): Client
    {
        $n = 0;
        return new Client(self::KEY, self::SECRET, $options + [
            'transport' => $transport,
            'sleeper' => function (int $s): void {
                $this->sleeps[] = $s;
            },
            'clock' => static fn (): string => '1765540800',
            'nonceFactory' => static function () use (&$n): string {
                return sprintf('nonce-%08d', ++$n);
            },
        ]);
    }

    public function testBodyIsSerialisedOnceAndSignedAsSent(): void
    {
        $t = new FakeTransport([FakeTransport::ok(['vehicles' => []])]);
        $params = ['from_lat' => 36.8987, 'to_name' => 'Antalya / Lara', 'note' => 'Çocuk koltuğu', 'passengers' => 3];

        $this->client($t)->searchVehicles($params);

        $req = $t->requests[0];
        $this->assertSame('{"from_lat":36.8987,"to_name":"Antalya / Lara","note":"Çocuk koltuğu","passengers":3}', $req['body']);
        $this->assertSame('https://tourertravel.com/api/partner/v1/search', $req['url']);
        $expected = Signer::signature('POST', '/api/partner/v1/search', '', '1765540800', 'nonce-00000001', $req['body'], self::SECRET);
        $this->assertSame($expected, $req['headers']['X-Partner-Signature']);
        $this->assertSame('application/json', $req['headers']['Content-Type']);
        $this->assertSame(self::KEY, $req['headers']['X-Partner-Key']);
    }

    public function testEmptyBodySerialisesAsObject(): void
    {
        $t = new FakeTransport([FakeTransport::ok()]);
        $this->client($t)->quoteVehicles([]);
        $this->assertSame('{}', $t->requests[0]['body']);
    }

    public function testQueryOrderIsKeptAndSignedAsSent(): void
    {
        $t = new FakeTransport([FakeTransport::ok(['status' => 'paid'])]);

        $this->client($t)->getOrderStatus('tok123', 'tr');

        $req = $t->requests[0];
        $this->assertSame('https://tourertravel.com/api/partner/v1/order_status?token=tok123&language=tr', $req['url']);
        $this->assertNull($req['body']);
        $this->assertArrayNotHasKey('Content-Type', $req['headers']);
        $expected = Signer::signature('GET', '/api/partner/v1/order_status', 'token=tok123&language=tr', '1765540800', 'nonce-00000001', '', self::SECRET);
        $this->assertSame($expected, $req['headers']['X-Partner-Signature']);
    }

    public function testNullQueryValuesAreDropped(): void
    {
        $t = new FakeTransport([FakeTransport::ok()]);
        $this->client($t)->listVehicles();
        $this->assertSame('https://tourertravel.com/api/partner/v1/vehicles', $t->requests[0]['url']);
    }

    public function testCustomBaseUrlPathIsSigned(): void
    {
        $t = new FakeTransport([FakeTransport::ok()]);
        $this->client($t, ['baseUrl' => 'https://example.test/api/partner/v1/'])->listVehicles();
        $expected = Signer::signature('GET', '/api/partner/v1/vehicles', '', '1765540800', 'nonce-00000001', '', self::SECRET);
        $this->assertSame($expected, $t->requests[0]['headers']['X-Partner-Signature']);
        $this->assertSame('https://example.test/api/partner/v1/vehicles', $t->requests[0]['url']);
    }

    public function testPatchAndCheckoutIdempotencyHeader(): void
    {
        $t = new FakeTransport([FakeTransport::ok(), FakeTransport::ok()]);
        $c = $this->client($t);
        $c->updateBooking(['booking_id' => 'TT-ABC123']);
        $c->createCheckout(['vehicle_id' => 37], 'idem-1');

        $this->assertSame('PATCH', $t->requests[0]['method']);
        $this->assertSame('POST', $t->requests[1]['method']);
        $this->assertSame('idem-1', $t->requests[1]['headers']['X-Idempotency-Key']);
    }

    public function testCancelBody(): void
    {
        $t = new FakeTransport([FakeTransport::ok(), FakeTransport::ok()]);
        $c = $this->client($t);
        $c->cancelOrder('tok');
        $c->cancelOrder('tok', 'Test sonrasi');
        $this->assertSame('{"order_token":"tok"}', $t->requests[0]['body']);
        $this->assertSame('{"order_token":"tok","reason":"Test sonrasi"}', $t->requests[1]['body']);
    }

    public function testReturnsDataField(): void
    {
        $t = new FakeTransport([FakeTransport::ok(['order_token' => 'x'])]);
        $this->assertSame(['order_token' => 'x'], $this->client($t)->createCheckout(['vehicle_id' => 1]));
    }

    public function testApiExceptionCarriesDetails(): void
    {
        $body = json_encode(['success' => false, 'error' => 'Validation failed', 'errors' => ['date' => 'required']]);
        $t = new FakeTransport([['status' => 422, 'headers' => [], 'body' => $body]]);

        try {
            $this->client($t)->payOrder(['order_token' => 'x']);
            $this->fail('exception expected');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->getStatus());
            $this->assertSame('Validation failed', $e->getError());
            $this->assertSame(['date' => 'required'], $e->getErrors());
            $this->assertSame($body, $e->getRawBody());
        }
    }

    public function testSuccessFalseOn200IsAnError(): void
    {
        $t = new FakeTransport([['status' => 200, 'headers' => [], 'body' => '{"success":false,"error":"nope"}']]);
        $this->expectException(ApiException::class);
        $this->client($t)->listVehicles();
    }

    public function testReadOnlyGetRetriesWithNewSignature(): void
    {
        $t = new FakeTransport([FakeTransport::fail(503), FakeTransport::fail(429, 'slow', ['retry-after' => '7']), FakeTransport::ok(['a' => 1])]);

        $this->assertSame(['a' => 1], $this->client($t)->listVehicles());

        $this->assertCount(3, $t->requests);
        $this->assertSame([1, 7], $this->sleeps);
        $nonces = array_map(static fn ($r) => $r['headers']['X-Partner-Nonce'], $t->requests);
        $this->assertCount(3, array_unique($nonces));
    }

    public function testSearchAndQuoteRetry(): void
    {
        $t = new FakeTransport([FakeTransport::fail(502), FakeTransport::ok(), FakeTransport::fail(504), FakeTransport::ok()]);
        $c = $this->client($t);
        $c->searchVehicles(['a' => 1]);
        $c->quoteVehicles(['a' => 1]);
        $this->assertCount(4, $t->requests);
    }

    public function testTransportErrorRetriesOnGet(): void
    {
        $t = new FakeTransport([new TransportException('timeout'), FakeTransport::ok()]);
        $this->client($t)->getMinAdvance(36.1, 30.2, 36.3, 30.4);
        $this->assertCount(2, $t->requests);
    }

    public function testRetriesStopAfterLimit(): void
    {
        $t = new FakeTransport([FakeTransport::fail(503), FakeTransport::fail(503), FakeTransport::fail(503)]);
        try {
            $this->client($t)->listVehicles();
            $this->fail('exception expected');
        } catch (ApiException $e) {
            $this->assertSame(503, $e->getStatus());
            $this->assertCount(3, $t->requests);
        }
    }

    public function testClientErrorIsNotRetried(): void
    {
        $t = new FakeTransport([FakeTransport::fail(401, 'Invalid signature')]);
        try {
            $this->client($t)->listVehicles();
            $this->fail('exception expected');
        } catch (ApiException $e) {
            $this->assertCount(1, $t->requests);
        }
    }

    #[DataProvider('writeCalls')]
    public function testWriteEndpointsNeverRetry(callable $call): void
    {
        $t = new FakeTransport([FakeTransport::fail(503), FakeTransport::ok()]);
        try {
            $call($this->client($t));
            $this->fail('exception expected');
        } catch (ApiException $e) {
            $this->assertSame(503, $e->getStatus());
        }
        $this->assertCount(1, $t->requests);
        $this->assertSame([], $this->sleeps);
    }

    public function testWriteEndpointsDoNotRetryTransportErrors(): void
    {
        $t = new FakeTransport([new TransportException('reset'), FakeTransport::ok()]);
        try {
            $this->client($t)->payOrder(['order_token' => 'x']);
            $this->fail('exception expected');
        } catch (TransportException $e) {
            $this->assertCount(1, $t->requests);
        }
    }

    public static function writeCalls(): array
    {
        return [
            'checkout' => [static fn (Client $c) => $c->createCheckout(['vehicle_id' => 1], 'k')],
            'payment' => [static fn (Client $c) => $c->payOrder(['order_token' => 'x'])],
            'booking' => [static fn (Client $c) => $c->updateBooking(['booking_id' => 'x'])],
            'cancel' => [static fn (Client $c) => $c->cancelOrder('x')],
        ];
    }

    public function testMethodsMatchOpenApiOperationIds(): void
    {
        $spec = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        $ids = [];
        foreach ($spec['paths'] as $item) {
            foreach ($item as $verb => $op) {
                if (is_array($op) && isset($op['operationId'])) {
                    $ids[] = $op['operationId'];
                }
            }
        }

        $methods = [];
        foreach ((new \ReflectionClass(Client::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if (!$m->isConstructor()) {
                $methods[] = $m->getName();
            }
        }
        sort($ids);
        sort($methods);

        $this->assertCount(9, $ids);
        $this->assertSame($ids, $methods);
    }

    public function testEmptyCredentialsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Client('', '');
    }
}
