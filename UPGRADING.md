# Upgrading from v3 to v4

v4 is a full modernization of the SDK. The endpoint method names you call are
mostly unchanged, so most migrations are mechanical: fix the construction, fix
the response handling, fix the exception names.

**Requirements:** PHP 8.3+ (was 8.2+).

---

## 1. Constructing the client

The entry point is now `Billbee`, not `Client`, and it takes a `Config`.

```php
// v3
use BillbeeDe\BillbeeAPI\Client;
use BillbeeDe\BillbeeAPI\ClientConfiguration;

$client = new Client(new ClientConfiguration($user, $apiPassword, $apiKey));

// v4
use BillbeeDe\BillbeeAPI\Billbee;

$billbee = Billbee::make($user, $apiPassword, $apiKey);
```

With options:

```php
use BillbeeDe\BillbeeAPI\Billbee;
use BillbeeDe\BillbeeAPI\Config;

$billbee = new Billbee(new Config(
    username: $user,
    apiPassword: $apiPassword,
    apiKey: $apiKey,
    requestsPerMinute: 50,
    logger: $psrLogger,
));
```

### Bring your own HTTP client

v4 is PSR-18 based. Guzzle is no longer a hard dependency — any PSR-18 client
works, and one is auto-discovered if you don't pass one.

```php
$billbee = new Billbee($config, httpClient: new \GuzzleHttp\Client());
```

Install a PSR-18 client if your project doesn't already have one:

```bash
composer require guzzlehttp/guzzle
# or
composer require symfony/http-client
```

### Removed config options

| Removed | Why |
| --- | --- |
| `dateTimeClass` | Dates are always `DateTimeImmutable`. The option was already dead in v3 — the date handler ignored it. |
| `verifySSL` | TLS configuration belongs to the PSR-18 client you inject. |
| `enableRequestLogging` | Renamed to `logRequests`; response bodies are separately gated by `logResponseBodies`. |

### Config is immutable via a single `with()`

```php
// v3
$config = $config->withLogger($logger)->withRequestLogging(true);

// v4
$config = $config->with(logger: $logger, logRequests: true);
```

---

## 2. Responses

The 24 `Get*Response` / `Acknowledge*Response` classes are gone, replaced by one
generic envelope: `BillbeeResponse<T>`.

```php
// v3
$response = $client->products()->getProducts(1, 10);
foreach ($response->data as $product) { ... }
$total = $response->paging->totalRows;

// v4
$response = $billbee->products()->getProducts();
foreach ($response as $product) { ... }        // iterable directly
$total = $response->paging->totalRows;         // unchanged
$first = $response->first();
$all   = $response->all();
```

`BillbeeResponse` implements `IteratorAggregate` and `Countable`, so `foreach`
and `count()` work on it directly.

### Errors are no longer silent

In v3 an API-level failure returned a response object with `errorCode = 4` and
empty data, and nothing checked it. In v4 that throws `ApiException`. If you had
code checking `->errorCode`, delete it — replace it with a `try/catch` if you
were handling failures, or with nothing if you weren't.

---

## 3. Query objects and pagination

List endpoints take an optional query object rather than a long positional
parameter list.

```php
// v3
$orders = $client->orders()->getOrders(
    1, 50, $minDate, null, [$shopId], [OrderState::PAID->value]
);

// v4
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Type\OrderState;

$orders = $billbee->orders()->getOrders(
    (new OrderQuery())
        ->minOrderDate($minDate)
        ->shopIds($shopId)
        ->orderStates(OrderState::PAID)
        ->pageSize(250)
);
```

Query objects are immutable and reusable, which makes them safe to build once
and hand to a queued job.

### Auto-pagination

Every list endpoint gained an `all*()` sibling returning a `Generator` that walks
every page lazily, so you no longer hand-roll the page loop:

```php
// v3
$page = 1;
do {
    $res = $client->orders()->getOrders($page, 250);
    foreach ($res->data as $order) { ... }
    $page++;
} while ($page <= $res->paging->totalPages);

// v4
foreach ($billbee->orders()->allOrders($query) as $order) { ... }
```

Memory stays constant regardless of result size, and requests are paced by the
built-in rate limiter.

---

## 4. Exceptions

The three flat v3 exceptions are replaced by a hierarchy rooted at
`BillbeeException`. Every exception carries `statusCode`, `requestId`, and
`responseBody` for debugging.

| v3 | v4 |
| --- | --- |
| `ConnectionException` | `TransportException` (network) or a specific subclass (HTTP status) |
| `QuotaExceededException` | `RateLimitException` (adds `->retryAfter`) |
| `InvalidIdException` | `NotFoundException` |

Full v4 hierarchy:

```
BillbeeException (abstract, extends RuntimeException)
├── ApiException              envelope reported ErrorCode != 0
├── AuthenticationException   401, 403
├── NotFoundException         404
├── RateLimitException        429  — ->retryAfter
├── ValidationException       400, 422 — ->errors
├── ServerException           5xx
├── TransportException        network / PSR-18 failure
└── SerializationException    malformed payload
```

`ConfigurationException` extends `LogicException` and sits outside this
hierarchy — it signals a programming error, not a runtime condition.

```php
// v3
try { ... } catch (QuotaExceededException $e) { sleep(60); }

// v4 — usually unnecessary, retries are automatic
try {
    ...
} catch (RateLimitException $e) {
    sleep($e->retryAfter ?? 60);
}
```

---

## 5. Automatic retries

v4 retries 429 and 5xx responses automatically with exponential backoff and full
jitter, honoring the `Retry-After` header. A client-side token bucket paces
requests so you rarely hit the limit at all.

```php
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;

new Config(
    ...,
    retryPolicy: new RetryPolicy(maxAttempts: 5, baseDelay: 1.0),
    requestsPerMinute: 50,   // null disables client-side pacing
);
```

Non-idempotent requests (POST, PATCH) are only retried on 429 or a connection
error that occurred before the request was sent, so retries never duplicate a
write.

---

## 6. Webhook verification (new)

v3 had no signature verification. If you consume Billbee webhooks, your endpoint
was unauthenticated.

```php
$verifier = $billbee->webhookVerifier();

$event = $verifier->parse($rawRequestBody, $signatureHeader);
// throws WebhookSignatureException on mismatch (timing-safe comparison)
```

---

## 7. Batch mode

v3's README documented `enableBatchMode()` / `executeBatch()`, but the
implementation had already been removed — calling them was a fatal error. The
documentation is gone in v4. Use `all*()` generators for bulk reads.
