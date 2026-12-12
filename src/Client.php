<?php

declare(strict_types=1);

namespace TourerTravel\Partner;

final class Client
{
    public const DEFAULT_BASE_URL = 'https://tourertravel.com/api/partner/v1';

    private const RETRYABLE_STATUS = [429, 502, 503, 504];
    private const SAFE_POST_PATHS = ['/search', '/quote'];

    private readonly string $baseUrl;
    private readonly string $basePath;
    private readonly int $timeout;
    private readonly int $maxRetries;
    private readonly Transport $transport;
    /** @var callable(int):void */
    private $sleeper;
    /** @var callable():string */
    private $clock;
    /** @var callable():string */
    private $nonceFactory;

    /**
     * @param array{baseUrl?:string,timeout?:int,maxRetries?:int,transport?:Transport,sleeper?:callable,clock?:callable,nonceFactory?:callable} $options
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiSecret,
        array $options = [],
    ) {
        if ($apiKey === '' || $apiSecret === '') {
            throw new \InvalidArgumentException('apiKey and apiSecret are required');
        }
        $this->baseUrl = rtrim($options['baseUrl'] ?? self::DEFAULT_BASE_URL, '/');
        $this->basePath = (string) parse_url($this->baseUrl, PHP_URL_PATH);
        $this->timeout = $options['timeout'] ?? 30;
        $this->maxRetries = max(0, $options['maxRetries'] ?? 2);
        $this->transport = $options['transport'] ?? new CurlTransport();
        $this->sleeper = $options['sleeper'] ?? static function (int $seconds): void {
            sleep($seconds);
        };
        $this->clock = $options['clock'] ?? static fn (): string => (string) time();
        $this->nonceFactory = $options['nonceFactory'] ?? static fn (): string => bin2hex(random_bytes(16));
    }

    public function searchVehicles(array $params): array
    {
        return $this->request('POST', '/search', [], $params);
    }

    public function quoteVehicles(array $params): array
    {
        return $this->request('POST', '/quote', [], $params);
    }

    public function listVehicles(?string $language = null): array
    {
        return $this->request('GET', '/vehicles', ['language' => $language]);
    }

    public function getMinAdvance(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        return $this->request('GET', '/min_advance', [
            'from_lat' => $fromLat,
            'from_lng' => $fromLng,
            'to_lat' => $toLat,
            'to_lng' => $toLng,
        ]);
    }

    public function createCheckout(array $params, ?string $idempotencyKey = null): array
    {
        $headers = $idempotencyKey !== null ? ['X-Idempotency-Key' => substr($idempotencyKey, 0, 128)] : [];

        return $this->request('POST', '/checkout', [], $params, $headers);
    }

    public function payOrder(array $params): array
    {
        return $this->request('POST', '/payment', [], $params);
    }

    public function getOrderStatus(string $token, ?string $language = null): array
    {
        return $this->request('GET', '/order_status', ['token' => $token, 'language' => $language]);
    }

    public function updateBooking(array $params): array
    {
        return $this->request('PATCH', '/booking', [], $params);
    }

    public function cancelOrder(string $orderToken, ?string $reason = null): array
    {
        $body = ['order_token' => $orderToken];
        if ($reason !== null) {
            $body['reason'] = $reason;
        }

        return $this->request('POST', '/cancel', [], $body);
    }

    /**
     * @param array<string,scalar|null> $query
     * @param array<string,mixed>|null $body
     * @param array<string,string> $extraHeaders
     */
    private function request(string $method, string $endpoint, array $query = [], ?array $body = null, array $extraHeaders = []): array
    {
        $queryString = http_build_query(array_filter($query, static fn ($v) => $v !== null), '', '&', PHP_QUERY_RFC3986);
        $payload = null;
        if ($body !== null) {
            $payload = json_encode(
                $body === [] ? new \stdClass() : $body,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        }

        $path = $this->basePath . $endpoint;
        $url = $this->baseUrl . $endpoint . ($queryString !== '' ? '?' . $queryString : '');
        $retryable = $method === 'GET' || ($method === 'POST' && in_array($endpoint, self::SAFE_POST_PATHS, true));
        $maxAttempts = $retryable ? $this->maxRetries + 1 : 1;

        for ($attempt = 1; ; $attempt++) {
            $headers = Signer::sign(
                $method,
                $path,
                $payload ?? '',
                $this->apiKey,
                $this->apiSecret,
                $queryString,
                ($this->clock)(),
                ($this->nonceFactory)(),
            );
            $headers += ['Accept' => 'application/json'];
            if ($payload !== null) {
                $headers['Content-Type'] = 'application/json';
            }
            $headers += $extraHeaders;

            try {
                $response = $this->transport->send($method, $url, $headers, $payload, $this->timeout);
            } catch (TransportException $e) {
                if ($attempt < $maxAttempts) {
                    ($this->sleeper)(min(2 ** ($attempt - 1), 8));
                    continue;
                }
                throw $e;
            }

            if ($response['status'] >= 200 && $response['status'] < 300) {
                return $this->decodeSuccess($response);
            }

            if ($attempt < $maxAttempts && in_array($response['status'], self::RETRYABLE_STATUS, true)) {
                $retryAfter = $this->retryAfter($response);
                ($this->sleeper)($retryAfter ?? min(2 ** ($attempt - 1), 8));
                continue;
            }

            throw $this->buildException($response);
        }
    }

    /**
     * @param array{status:int,headers:array<string,string>,body:string} $response
     */
    private function decodeSuccess(array $response): array
    {
        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            throw new ApiException($response['status'], 'Response is not valid JSON', [], $response['body']);
        }
        if (($decoded['success'] ?? true) === false) {
            throw $this->buildException($response);
        }
        $data = $decoded['data'] ?? [];

        return is_array($data) ? $data : [$data];
    }

    /**
     * @param array{status:int,headers:array<string,string>,body:string} $response
     */
    private function buildException(array $response): ApiException
    {
        $decoded = json_decode($response['body'], true);
        $error = '';
        $errors = [];
        if (is_array($decoded)) {
            $error = is_string($decoded['error'] ?? null) ? $decoded['error'] : '';
            $errors = is_array($decoded['errors'] ?? null) ? $decoded['errors'] : [];
        }

        return new ApiException($response['status'], $error, $errors, $response['body'], $this->retryAfter($response));
    }

    /**
     * @param array{status:int,headers:array<string,string>,body:string} $response
     */
    private function retryAfter(array $response): ?int
    {
        $value = $response['headers']['retry-after'] ?? null;

        return $value !== null && ctype_digit($value) ? min((int) $value, 60) : null;
    }
}
