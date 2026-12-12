<?php

declare(strict_types=1);

namespace TourerTravel\Partner\Tests;

use TourerTravel\Partner\Transport;
use TourerTravel\Partner\TransportException;

final class FakeTransport implements Transport
{
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:?string}> */
    public array $requests = [];
    /** @var list<array|\Throwable> */
    private array $queue;

    public function __construct(array $queue)
    {
        $this->queue = $queue;
    }

    public static function ok(array $data = [], int $status = 200): array
    {
        return ['status' => $status, 'headers' => [], 'body' => json_encode(['success' => true, 'message' => 'ok', 'data' => $data])];
    }

    public static function fail(int $status, string $error = 'fail', array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => json_encode(['success' => false, 'error' => $error])];
    }

    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('No queued response');
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }
}
