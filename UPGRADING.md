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

v4 is PSR-18 based. Guzzle is no longer a hard dependency, any PSR-18 client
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
| `dateTimeClass` | Dates are always `DateTimeImmutable`. The option was already dead in v3, the date handler ignored it. |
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

The 24 `Get*Response` / `Acknowledge*Response` classes are gone.

A single-resource read now returns the model itself:

```php
// v3
$response = $client->orders()->getOrder(123);
$order = $response->data;

// v4
$order = $billbee->orders()->find(123);
$order = $billbee->orders()->findOrNull(123);   // null instead of throwing
```

A list read is a lazy collection. The endpoint *is* the collection:

```php
// v3
$response = $client->products()->getProducts(1, 10);
foreach ($response->data as $product) { ... }

// v4
foreach ($billbee->products() as $product) { ... }
```

Building or filtering a collection performs no HTTP request. Pages are fetched as
you iterate and stop when you `break`.

When you need paging metadata, ask for one page. That returns
`BillbeeResponse<T>`, which is iterable and countable:

```php
$page = $billbee->products()->page();

$page->paging->totalRows;
$page->paging->hasMorePages();
```

### Errors are no longer silent

In v3 an API-level failure returned a response object with `errorCode = 4` and
empty data, and nothing checked it. In v4 that throws `ApiException`. If you had
code checking `->errorCode`, delete it. Replace it with a `try/catch` if you were
handling failures, or with nothing if you were not.

### Writes return void

Methods that do not produce a resource return `void` rather than `bool`. Since
v4 throws on failure, a boolean that could only ever be `true` carried no
information:

```php
// v3
if (!$client->orders()->addOrderShipment($id, $shipment)) { ... }

// v4
$billbee->orders()->addShipment($id, $shipment);   // throws on failure
```

## 3. Method names, queries, and pagination

Method names no longer repeat the resource. `orders()->getOrders()` becomes
`foreach ($billbee->orders())`.

| v3 | v4 |
| --- | --- |
| `orders()->getOrders($q)` | `foreach ($billbee->orders()->where($q))` |
| `orders()->getOrder(1)` | `orders()->find(1)` |
| `orders()->getOrderByOrderNumber('A')` | `orders()->findByNumber('A')` |
| `orders()->createOrder($o, 5)` | `orders()->create($o, 5)` |
| `orders()->patchOrder(1, $f)` | `orders()->patch(1, $f)` |
| `orders()->setOrderState(1, 3)` | `orders()->setState(1, OrderState::PAID)` |
| `orders()->addOrderTags(1, $t)` | `orders()->addTags(1, ...$t)` |
| `products()->getProducts()` | `foreach ($billbee->products())` |
| `products()->getProduct(1)` | `products()->find(1)` |
| `products()->deleteProduct(1)` | `products()->delete(1)` |
| `webHooks()->getWebHooks()` | `foreach ($billbee->webhooks())` |
| `webHooks()->deleteWebHookById($id)` | `webhooks()->delete($id)` |
| `customers()->getCustomerAddresses($id)` | `customers()->addresses($id)` |

Note that `webHooks()` is now `webhooks()`.

Filters move from positional parameters to immutable query objects:

```php
// v3
$orders = $client->orders()->getOrders(
    1, 50, $minDate, null, [$shopId], [OrderState::PAID->value]
);

// v4
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Type\OrderState;

$query = (new OrderQuery())
    ->minOrderDate($minDate)
    ->shopIds($shopId)
    ->orderStates(OrderState::PAID)
    ->pageSize(250);

foreach ($billbee->orders()->where($query) as $order) { ... }
```

### Pagination

```php
// v3
$page = 1;
do {
    $res = $client->orders()->getOrders($page, 250);
    foreach ($res->data as $order) { ... }
    $page++;
} while ($page <= $res->paging->totalPages);

// v4
foreach ($billbee->orders()->where($query) as $order) { ... }
```

Memory stays constant regardless of result size, and requests are paced by the
built-in rate limiter.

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
├── RateLimitException        429 , ->retryAfter
├── ValidationException       400, 422, ->errors
├── ServerException           5xx
├── TransportException        network / PSR-18 failure
└── SerializationException    malformed payload
```

`ConfigurationException` extends `LogicException` and sits outside this
hierarchy, it signals a programming error, not a runtime condition.

```php
// v3
try { ... } catch (QuotaExceededException $e) { sleep(60); }

// v4, usually unnecessary, retries are automatic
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
implementation had already been removed, calling them was a fatal error. The
documentation is gone in v4. Iterate the endpoint directly for bulk reads.
