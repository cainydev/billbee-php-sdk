[![Packagist](https://img.shields.io/packagist/v/cainy/billbee-php-sdk.svg)](https://packagist.org/packages/cainy/billbee-php-sdk)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](./LICENSE)
[![PHP Version](https://img.shields.io/packagist/php-v/cainy/billbee-php-sdk.svg)](https://packagist.org/packages/cainy/billbee-php-sdk)

# Billbee API SDK for PHP

A modern PHP client for the [Billbee](https://www.billbee.io) API.

- **PSR-18 / PSR-17 / PSR-3** — bring your own HTTP client and logger
- **Automatic retries** with exponential backoff, full jitter, and `Retry-After` support
- **Client-side rate limiting** so you stay under Billbee's quota
- **Lazy auto-pagination** — iterate millions of rows at constant memory
- **Typed exception hierarchy** — no more silently-ignored error codes
- **Webhook signature verification** — timing-safe HMAC
- **PHPStan level max**, no baseline

Upgrading from v3? See [UPGRADING.md](./UPGRADING.md).

## Requirements

- PHP 8.3+
- A [PSR-18](https://www.php-fig.org/psr/psr-18/) HTTP client
- A Billbee API key — email [support@billbee.de](mailto:support@billbee.de) with a short note about what you're building
- The API module enabled in your account ([settings](https://app.billbee.io/app_v2/settings/api/general))

## Install

```bash
composer require cainy/billbee-php-sdk
```

If your project doesn't already ship a PSR-18 client, add one:

```bash
composer require guzzlehttp/guzzle
# or
composer require symfony/http-client
```

## Quick start

```php
use BillbeeDe\BillbeeAPI\Billbee;

$billbee = Billbee::make(
    username: 'your-billbee-username',
    apiPassword: 'your-api-password',
    apiKey: 'your-api-key',
);

$products = $billbee->products()->getProducts();

foreach ($products as $product) {
    printf("%s — %s — %.2f\n", $product->id, $product->sku, $product->price);
}
```

## Configuration

```php
use BillbeeDe\BillbeeAPI\Billbee;
use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;

$config = new Config(
    username: 'username',
    apiPassword: 'api-password',
    apiKey: 'api-key',
    timeout: 30.0,
    retryPolicy: new RetryPolicy(maxAttempts: 5, baseDelay: 1.0),
    requestsPerMinute: 50,      // null to disable client-side pacing
    logRequests: true,
    logger: $psrLogger,
);

$billbee = new Billbee($config, httpClient: new \GuzzleHttp\Client());
```

`Config` is immutable; derive variants with `with()`:

```php
$verbose = $config->with(logRequests: true, logResponseBodies: true);
```

Credentials are always redacted from log output.

## Pagination

Every list endpoint has an `all*()` sibling that walks pages lazily:

```php
foreach ($billbee->orders()->allOrders() as $order) {
    // constant memory, automatically paced against the rate limit
}
```

Or page manually when you need the control:

```php
$response = $billbee->orders()->getOrders($query);

$response->paging->page;
$response->paging->totalPages;
$response->paging->hasMorePages();
```

## Queries

List endpoints take an immutable query object instead of a long parameter list:

```php
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Type\OrderState;

$query = (new OrderQuery())
    ->minOrderDate(new DateTimeImmutable('-7 days'))
    ->orderStates(OrderState::PAID, OrderState::SHIPPED)
    ->pageSize(250);

foreach ($billbee->orders()->allOrders($query) as $order) {
    // ...
}
```

Because queries are plain immutable values, they serialize cleanly into a queued
job.

## Error handling

```php
use BillbeeDe\BillbeeAPI\Exception\BillbeeException;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Exception\RateLimitException;

try {
    $order = $billbee->orders()->getOrder(12345);
} catch (NotFoundException) {
    // no such order
} catch (RateLimitException $e) {
    // only reached after retries are exhausted
    sleep($e->retryAfter ?? 60);
} catch (BillbeeException $e) {
    report($e->getMessage(), $e->statusCode, $e->requestId);
}
```

| Exception | Raised on |
| --- | --- |
| `ApiException` | Billbee envelope reported a non-zero `ErrorCode` |
| `AuthenticationException` | 401, 403 |
| `NotFoundException` | 404 |
| `RateLimitException` | 429 — carries `retryAfter` |
| `ValidationException` | 400, 422 — carries `errors` |
| `ServerException` | 5xx |
| `TransportException` | network failure |
| `SerializationException` | malformed payload |

All extend `BillbeeException` and carry `statusCode`, `requestId`, and
`responseBody`.

## Webhooks

```php
use BillbeeDe\BillbeeAPI\Exception\WebhookSignatureException;

$verifier = $billbee->webhookVerifier();

try {
    $event = $verifier->parse($request->getContent(), $request->header('X-Billbee-Signature'));
} catch (WebhookSignatureException) {
    abort(401);
}

match ($event->type) {
    'order.created' => handleNewOrder($event->payload),
    default => null,
};
```

Signatures are compared with `hash_equals`, so verification is timing-safe.

> **Verify the scheme before relying on it.** Billbee does not publicly document
> its webhook signature format, so this implements the de-facto standard used by
> GitHub, Stripe, and Shopify: `HMAC-SHA256(rawRequestBody, webhookSecret)`, sent
> as hex or base64 with an optional `sha256=` prefix. If Billbee differs, adapt
> `WebhookVerifier::expectedDigest()` — the rest of the class stays valid. Please
> open an issue if you confirm the real scheme.

## Testing your integration

Inject any PSR-18 client — no network required:

```php
use Http\Mock\Client as MockClient;

$http = new MockClient();
$http->addResponse($psr7Response);

$billbee = new Billbee($config, httpClient: $http);
```

## Official API documentation

[https://app.billbee.io/swagger/ui/index](https://app.billbee.io/swagger/ui/index)

## Development

```bash
composer test       # PHPUnit
composer analyse    # PHPStan (level max)
composer fix-cs     # PHP-CS-Fixer
composer ci         # all three
```

## Contributing

Fork the repository and open a pull request.

## License

MIT — see [LICENSE](./LICENSE).
