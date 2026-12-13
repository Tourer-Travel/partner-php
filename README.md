<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/logo-dark.png">
    <img src=".github/logo-light.png" alt="Tourer Travel" width="240">
  </picture>
</p>

# Tourer Travel Partner API - PHP

[![CI](https://github.com/Tourer-Travel/partner-php/actions/workflows/ci.yml/badge.svg)](https://github.com/Tourer-Travel/partner-php/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Tourer Travel Partner API için PHP istemcisi. İstekleri HMAC-SHA256 ile imzalar ve webhook imzasını doğrular. Bağımlılığı yoktur, yalnız `ext-curl`, `ext-json` ve `ext-hash` gerekir.

[English](#english) | Türkçe

Durum: 0.x sürümü. Belgeler: https://docs.tourertravel.com/tr/partner-api/

## Kurulum

PHP 8.1 veya üstü gerekir. Kurulum:

```bash
composer require tourertravel/partner-php
```

## Hızlı başlangıç

`api_key` ve `api_secret` değerlerini acenta panelinin API ayarlarından alın. Test için `pk_test_` ile başlayan anahtarı kullanın.

```php
<?php

use TourerTravel\Partner\ApiException;
use TourerTravel\Partner\Client;

$client = new Client((string) getenv('TOURER_API_KEY'), (string) getenv('TOURER_API_SECRET'));

try {
    $result = $client->searchVehicles([
        'from_lat' => 36.8987,
        'from_lng' => 30.8005,
        'to_lat' => 36.86,
        'to_lng' => 31.05,
        'date' => '2027-05-15',
        'time' => '14:00',
        'passengers' => 3,
        'currency' => 'EUR',
    ]);
} catch (ApiException $e) {
    echo $e->getStatus() . ' ' . $e->getError();
}
```

Her yöntem yanıttaki `data` alanını dizi olarak döndürür. İstek alanları için Partner API belgesine bakın. Yöntemler: `searchVehicles`, `quoteVehicles`, `listVehicles`, `getMinAdvance`, `createCheckout`, `payOrder`, `getOrderStatus`, `updateBooking`, `cancelOrder`. İsimler OpenAPI dosyasındaki `operationId` değerleriyle aynıdır.

## Seçenekler

```php
$client = new Client($key, $secret, [
    'baseUrl' => 'https://tourertravel.com/api/partner/v1',
    'timeout' => 30,
    'maxRetries' => 2,
]);
```

- Yeniden deneme yalnız salt okunur isteklerde yapılır: `GET` uçları, `/search` ve `/quote`. Bağlantı hatasında ve `429`, `502`, `503`, `504` yanıtlarında denenir. Her denemede yeni zaman damgası ve nonce ile yeniden imzalanır.
- Yazma uçlarında (`/checkout`, `/payment`, `/booking`, `/cancel`) otomatik yeniden deneme yoktur. `createCheckout` için ikinci parametre olarak `X-Idempotency-Key` verebilirsiniz.
- Hata durumunda `ApiException` fırlatılır: `getStatus()`, `getError()`, `getErrors()`, `getRawBody()`, `getRetryAfter()`. Ağ hatasında `TransportException` fırlatılır.

## Webhook doğrulama

Ham gövdeyi ve başlıkları verin. Gizli anahtar API gizli anahtarından ayrıdır.

```php
<?php

use TourerTravel\Partner\Webhook;

$payload = file_get_contents('php://input');

if (!Webhook::verify($payload, $_SERVER, (string) getenv('TOURER_WEBHOOK_SECRET'))) {
    http_response_code(401);
    exit;
}

$event = json_decode($payload, true);
http_response_code(200);
```

Zaman damgası toleransı 60 saniyedir. Gizli anahtar yenilendikten sonraki ilk dakikada gelen `X-Tourer-Signature-Previous` başlığı da denenir.

## İmza işlevi

`Signer::sign()` başlıkları tek başına üretir. Kendi HTTP istemcinizi kullanacaksanız işe yarar. Gövdeyi bir kez metne çevirin ve aynı metni gönderin.

```php
$headers = \TourerTravel\Partner\Signer::sign('POST', '/api/partner/v1/search', $bodyJson, $apiKey, $apiSecret);
```

## Önemli uyarılar

- Test modu da kayıt oluşturur. `pk_test_` anahtarıyla açılan siparişler test rezervasyonu olur ama yine de kayıttır. Denemeden sonra `cancelOrder()` ile iptal edin.
- `api_secret` yalnız sunucunuzda kalmalıdır. Tarayıcıya, mobil uygulamaya veya kaynak koda koymayın.

## Testler

```bash
composer install
vendor/bin/phpunit
```

Testler ağa çıkmaz. İmza testleri Partner API belgesindeki iki test vektörünü birebir kullanır.

## Lisans

MIT. Ayrıntı için `LICENSE` dosyasına bakın.

---

## English

PHP client for the Tourer Travel Partner API. It signs requests with HMAC-SHA256 and verifies webhook signatures. It has no dependencies, only `ext-curl`, `ext-json` and `ext-hash` are required.

Status: 0.x release. Docs: https://docs.tourertravel.com/en/partner-api/

### Install

Requires PHP 8.1 or later. Install:

```bash
composer require tourertravel/partner-php
```

### Quick start

Get `api_key` and `api_secret` from the API settings of the agency panel. Use a key that starts with `pk_test_` for testing.

```php
<?php

use TourerTravel\Partner\ApiException;
use TourerTravel\Partner\Client;

$client = new Client((string) getenv('TOURER_API_KEY'), (string) getenv('TOURER_API_SECRET'));

try {
    $result = $client->searchVehicles([
        'from_lat' => 36.8987,
        'from_lng' => 30.8005,
        'to_lat' => 36.86,
        'to_lng' => 31.05,
        'date' => '2027-05-15',
        'time' => '14:00',
        'passengers' => 3,
        'currency' => 'EUR',
    ]);
} catch (ApiException $e) {
    echo $e->getStatus() . ' ' . $e->getError();
}
```

Each method returns the `data` field of the response as an array. See the Partner API reference for request fields. Methods: `searchVehicles`, `quoteVehicles`, `listVehicles`, `getMinAdvance`, `createCheckout`, `payOrder`, `getOrderStatus`, `updateBooking`, `cancelOrder`. Names match the `operationId` values in the OpenAPI file.

### Behaviour

- Automatic retries happen only on read-only requests: the `GET` endpoints, `/search` and `/quote`. They are retried on connection errors and on `429`, `502`, `503`, `504`. Each attempt is re-signed with a fresh timestamp and nonce.
- Write endpoints (`/checkout`, `/payment`, `/booking`, `/cancel`) are never retried automatically. `createCheckout` accepts an `X-Idempotency-Key` as its second argument.
- Failures throw `ApiException` with `getStatus()`, `getError()`, `getErrors()`, `getRawBody()` and `getRetryAfter()`. Network failures throw `TransportException`.

### Webhook verification

Pass the raw body and the headers. The webhook secret is separate from the API secret.

```php
if (!\TourerTravel\Partner\Webhook::verify($payload, $_SERVER, (string) getenv('TOURER_WEBHOOK_SECRET'))) {
    http_response_code(401);
    exit;
}
```

The timestamp tolerance is 60 seconds. `X-Tourer-Signature-Previous` is also checked during the first minute after a secret rotation.

### Warnings

- Test mode still creates records. Orders created with a `pk_test_` key become test reservations but they are real records. Cancel them with `cancelOrder()` after your tests.
- Keep `api_secret` on your server only. Never put it in a browser, a mobile app or source code.

### License

MIT. See the `LICENSE` file.
