# Changelog

## v4.1.0

### Fixed
- **Retries now pass through pacing and logging on every attempt.** The default
  middleware order was `UserAgent -> Logging -> RateLimit -> Retry`, so attempts 2
  and later skipped the token bucket and produced no log records. It is now
  `UserAgent -> Retry -> RateLimit -> Logging`.

### Added
- `RetryPolicy::none()`: a single attempt, never retried. Use it in queue workers
  so a 429 throws `RateLimitException` at once instead of sleeping.
- `RateLimiter` interface, implemented by `TokenBucket`, and a
  `Config::$rateLimiter` option to share one rate limit across processes (e.g. via
  Redis). It takes precedence over `requestsPerMinute`.
- `Stock::adjust($product, $delta, $reason)`: builds a stock update from a
  quantity delta.
- `composer.json` now declares `"replace": {"cainy/billbee-api": "self.version"}`
  for the package rename.

## v4.0.0

A full modernization of the SDK. See [UPGRADING.md](./UPGRADING.md) for migration
instructions.

### Breaking changes
- **Requires PHP 8.3+** (was 8.2).
- `Client` is now `Billbee`; `ClientConfiguration` is now `Config`.
- **PSR-18 transport.** Guzzle is no longer a hard dependency. Inject any PSR-18
  client, or let one be auto-discovered.
- **Dropped `jms/serializer`** in favour of `symfony/serializer`. Wire formats are
  unchanged.
- **All 24 `Get*Response` classes removed.** Single reads return the model;
  `page()` returns a generic `BillbeeResponse<T>` when paging metadata is needed.
- **API errors now throw.** A non-zero `ErrorCode` in the response envelope raises
  `ApiException` instead of being silently returned and ignored.
- **New exception hierarchy** rooted at `BillbeeException`. `ConnectionException`,
  `QuotaExceededException`, and `InvalidIdException` are removed in favour of
  `TransportException`, `RateLimitException`, and `NotFoundException`.
- List endpoints take immutable query objects via `where()` instead of long
  positional parameter lists.
- Removed the `dateTimeClass` config option. Dates are always
  `DateTimeImmutable`. The option was already non-functional.
- Removed the `verifySSL` config option, TLS settings belong to the injected
  PSR-18 client.
- Config's `withLogger()` / `withDateTimeClass()` / `withRequestLogging()` are
  replaced by a single generic `with(...$overrides)`.
- Unknown enum values and unparseable dates now throw `SerializationException`
  instead of silently falling back to a default or `null`.

### API surface

The public API is built around lazy collections. An endpoint is the collection:
`foreach ($billbee->orders())` walks every page. Building or filtering a
collection performs no HTTP request; pages are fetched as you iterate and stop
when you `break`.

- Method names no longer repeat the resource. `orders()->getOrders()` is
  `foreach ($billbee->orders())`, `getOrder(1)` is `find(1)`,
  `deleteWebHookById($id)` and `deleteWebHook($h)` collapse into
  `delete(WebHook|string)`.
- Single reads return the model. `find()` returns an `Order`, not an envelope.
  `findOrNull()` returns null instead of throwing on 404.
- `page()` returns `BillbeeResponse<T>` when you need paging metadata.
- `count()` reads `totalRows` from a single row request rather than traversing.
- `where()` applies an immutable query and returns a new collection.
- Nested resources are collections too: `customers()->addresses($id)`.
- Writes return `void` rather than `bool`. Since v4 throws on failure, a boolean
  that could only ever be `true` carried no information.
- `webHooks()` is now `webhooks()`.
- Backed enums replace raw scalars wherever the value set is fixed:
  `setState(int, OrderState)`, `Shipment::$carrierId`, `Product::$condition`,
  `Payment::$paymentMethod`, `Order::$paymentMethod`, `Invoice::$paymentTypeId`.
  Fields backed by an open vendor list stay strings and expose a typed
  `partner(): ?Partner` accessor, because a strict enum would reject legitimate
  new values.

### Added
- **Automatic retries** for 429 and 5xx with exponential backoff, full jitter, and
  `Retry-After` support. Non-idempotent requests are only retried when it is safe
  to do so.
- **Client-side rate limiting** via a token bucket, keeping you under quota.
- **Lazy auto-pagination**: endpoints are iterable collections that walk every
  page at constant memory.
- **Webhook signature verification** (`WebhookVerifier`) using timing-safe HMAC
  comparison. Previously absent entirely. Note that Billbee does not publicly
  document its signature scheme, so this assumes the de-facto standard
  `HMAC-SHA256(rawBody, secret)`; override `expectedDigest()` if it differs.
- Middleware pipeline for retry, rate limiting, logging, and user agent.
- `requestId` captured on every exception for support escalation.
- GitHub Actions CI across PHP 8.3, 8.4, and 8.5.

### Fixed
- **Credentials are redacted from logs.** v3 logged the full request options,
  leaking HTTP Basic credentials and the API key into debug output.
- Removed a stray `use T;` import in `Client.php` referencing a nonexistent class.
- README documented `enableBatchMode()` / `executeBatch()`, which had already been
  removed from the source. Calling them was a fatal error.
- Dates that failed to parse silently became `null`, hiding malformed payloads.
- `getOrderByOrderNumber()` used `urlencode()` on a URL path segment, encoding
  spaces as `+` rather than `%20`. An external order reference containing a space
  resolved to the wrong URL. All path segments now use `rawurlencode()`.

## v2.2.1 (10 Oct 2023)
Bugfixes:
- `SoldProduct::getSkuOrId()` returns ?string [#71](https://github.com/billbeeio/billbee-php-sdk/issues/71)
- `SoldProduct::getEan()` returns ?string [#71](https://github.com/billbeeio/billbee-php-sdk/issues/71)

## v2.2.0 (29 Mar 2023)
Stable release

## v2.2.0-RC1 (18 Aug 2022)
- Copyright updated
- Replaced the `mintware-de/data-model-mapper` serializer with `jms/serializer`
- Updated `phpstan/phpstan` to `^1.8.2`
- Increased the SCA level to 6
- Added Getters/Setters to models
- Typing improved
- Added additional fields 
  - Customer
    - Meta Fields
  - Invoice
    - VatFlags
    - ShippingCountry
    - Title
    - Salutation
    - AdditionalFees
    - MerchantVatId
    - CustomerVatId
  - InvoicePosition
    - totalVatAmount
    - rebatePercent
  - Order
    - RebateDifference
    - Shipments
    - HistoryEntries
    - LastModifiedAt
    - ApiAccountId
    - ApiAccountName
    - MerchantVatId
    - CustomerVatId
    - PaymentReference
  - Shipment
    - CarrierId
    - Type [#56](https://github.com/billbeeio/billbee-php-sdk/issues/56)
  - SoldProduct
    - skuOrId
- Added new models
  - CustomerMetaData
  - InvoiceAdditionalFee
  - OrderHistoryEntry
  - OrderUser
  - StockProduct
  - VatFlags
  - ShipmentType
  - ShippingCarrier
- Changed the default value
  - `Product::$sku: '' => null`
  - `Product::$ean: '' => null`
  - `Product::$manufacturer: '' => null`
  - `Product::$costPrice: 0.00 => null`
  - `Product::$stockDesired: 0.00 => null`
  - `Product::$stockCurrent: 0.00 => null`
  - `Product::$stockWarning: 0.00 => null`
  - `Product::$stockCode: '' => null`
  - `Product::$stockReduceItemsPerSale: 1.00 => null`
  - `Product::$weight: 0 => null`
  - `Product::$weightNet: 0 => null`
  - `Product::$unit: Product::UNIT_PIECE => null`
  - `Product::$unitsPerItem: 1.0 => null`
  - `Product::$soldAmount: 0 => null`
  - `Product::$soldSumGross: 0.0 => null`
  - `Product::$soldSumNet: 0.0 => null`
  - `Product::$soldSumNetLast30Days: 0.0 => null`
  - `Product::$soldSumGrossLast30Days: 0.0 => null`
  - `Product::$soldAmountLast30Days: 0 => null`
  - `Product::$shippingProductId: 0 => null` [#41](https://github.com/billbeeio/billbee-php-sdk/issues/41), [#55](https://github.com/billbeeio/billbee-php-sdk/issues/55) 
  - `Product::$deliveryTime: Product::DELIVERY_NA => null`
  - `Product::$recipient: Product::RECIPIENT_NA => null`
  - `Product::$occasion: Product::OCCASION_NA => null`
  - `Product::$countryOfOrigin: '' => null`
  - `Product::$exportDescription: '' => null`
  - `Product::$taricNumber: '' => null`
  - `Product::$condition: ProductCondition::BRAND_NEW => null` [#41](https://github.com/billbeeio/billbee-php-sdk/issues/41)
  - `CustomerResult::$id: null => 0`
  - `ShippingProvider::$name: '' => null`
  - `ShippingProvider::$products: '' => []`
  - `Source::$source: '' => null`
  - `Source::$sourceId: '' => null`
  - `Source::$apiAccountName: '' => null`
  - `Source::$stockSyncInactive: false => null`
  - `Source::$unitsPerItem: 1.00 => null`
  - `WebHook::$headers: null => []`
  - `WebHook::$properties: null => []`
  - `BaseResponse::$paging: [] => null`
  - `BaseResponse::$errorMessage: '' => null`
  - `BaseResponse::$data: [] => null`
- Made `BaseResponse` generic.
- Removed `JsonSerializable` implementation in `Stock`
- 
## v2.1.0 (6 Aug 2022)

- Updated psr/log to ^1.1.0 || ^2.0.0 || ^3.0.0

## v2.0.0 (28 Oct 2021)

- Updated guzzlehttp/guzzle to V7.4.0
- Updated psr/log to 1.1.0
- Updated the Billbee API Endpoint

## v1.9.0 (1 Jun 2021)

New Features:
- `DELETE /api/v1/customers/addresses/{id}` added. (`Client::patchAddress($id, $model)`) ([PR #40](https://github.com/billbeeio/billbee-php-sdk/pull/40))
- Added missing mappings ([PR #40](https://github.com/billbeeio/billbee-php-sdk/pull/40))
  - `Address::$id`
  - `Order::$payments`
- Added the `Payment` model ([PR #40](https://github.com/billbeeio/billbee-php-sdk/pull/40))

## v1.8.3 (4 May 2021)

Bugfixes
- URL encode the `$extRef` in `getOrderByOrderNumber` and the `$externalId` in `getOrderByPartner` before sending the request to the API.

## v2.0.0-RC3 (21 Apr 2021)

Changed the required PHP CPU architecture to 64bit

## v2.0.0-RC2 (15 Mar 2021)

Updated from master

## v1.8.2 (15 Mar 2021)

Bugfixes
- SoldAmount fixed  ([PR #39](https://github.com/billbeeio/billbee-php-sdk/pull/39))

## v2.0.0-RC1 (22 Feb 2021)

_See [UPGRADE.md](UPGRADE.md) for migration details._

New Features
- PHP 8 added to composer.json

Misc:
- Copyright updated ([PR #34](https://github.com/billbeeio/billbee-php-sdk/pull/34))
- Added phpstan for static code analysis ([PR #36](https://github.com/billbeeio/billbee-php-sdk/pull/36))

Breaking changes:
- The code has been reorganized. The client does not implement the endpoints directly anymore. ([PR #35](https://github.com/billbeeio/billbee-php-sdk/pull/35))
  -Updated the min. PHP Version to 7.3 ([PR #37](https://github.com/billbeeio/billbee-php-sdk/pull/37))

## v1.8.1 (22 Feb 2021)

New Features
- PHP 8 added to composer.json

## v1.8.0 (9 Dec 2019)

New features:
- `DELETE /api/v1/products/{id}` added. (`Client::deleteProduct($id)`) ([PR #31](https://github.com/billbeeio/billbee-php-sdk/pull/31))
- Added missing fields to the product model ([PR #32](https://github.com/billbeeio/billbee-php-sdk/pull/32))
  - `Product::$condition`
  - `Product::$widthCm`
  - `Product::$lengthCm`
  - `Product::$heightCm`
  - `Product::$billOfMaterial`
- `GET /api/v1/products/PatchableFields` added. (`Client::getPatchableProductFields()`) ([PR #33](https://github.com/billbeeio/billbee-php-sdk/pull/33))
- `PATCH /api/v1/products/{id}` added. (`Client::patchProduct($productId, $model)`) ([PR #33](https://github.com/billbeeio/billbee-php-sdk/pull/33))

## v1.7.0 (15 Nov 2019)
New features:
- `GET /api/v1/cloudstorages` added. (`Client::getCloudStorages()`) ([PR #18](https://github.com/billbeeio/billbee-php-sdk/pull/18))
- `GET /api/v1/products/category` added. (`Client::getCategories()`) ([PR #19](https://github.com/billbeeio/billbee-php-sdk/pull/19))
- `GET /api/v1/layouts` added. (`Client::getLayouts()`) ([PR #20](https://github.com/billbeeio/billbee-php-sdk/pull/20))
- Added `$templateId` and `$sendToCloudId` to `Client::createInvoice()` ([PR #20](https://github.com/billbeeio/billbee-php-sdk/pull/20))
- `POST /api/v1/products` added. (`Client::createProduct($product)`) ([PR #25](https://github.com/billbeeio/billbee-php-sdk/pull/25))
- `POST /api/v1/search` added. (`Client::search()`) ([PR #26](https://github.com/billbeeio/billbee-php-sdk/pull/26))

Bug fixes:
- Unit tests fixed ([PR #23](https://github.com/billbeeio/billbee-php-sdk/pull/23))
- Default values in the `Product` class fixed ([PR #23](https://github.com/billbeeio/billbee-php-sdk/pull/23))

Misc:
- Added composer scripts for development ([PR #24](https://github.com/billbeeio/billbee-php-sdk/pull/24))
- Added a code documentation generator ([PR #24](https://github.com/billbeeio/billbee-php-sdk/pull/24))
- Fixed code style ([PR #24](https://github.com/billbeeio/billbee-php-sdk/pull/24))

## v1.6.2 (16 Sep 2019)

New features:
- Added the `SoldProduct` model which is used in `OrderItem::$product`

Bug Fixes:
- Added a mapping for `Order::$paymentTransactionId` and `Order::$deliverySourceCountryCode`

## v1.6.1 (24 Jul 2019)

Bug Fixes:
- Fixed `use-before-initialize` bug in the `Client::__construct` ([PR #15](https://github.com/billbeeio/billbee-php-sdk/pull/15))
- Fixed empty response bug ([PR #17](https://github.com/billbeeio/billbee-php-sdk/pull/17))

## v1.6.0 (1 Apr 2019)

New features:
- Added a `DiagnosticsLogger` for debugging

## v1.5.0 (7 Mar 2019)

New features:
- `POST /api/v1/shipment/shipwithlabel` added. (`Client::shipWithLabel(Model\ShipmentWithLabel)`)

## v1.4.1 (7 Jan 2019)

Bug Fixes:
- `Order::$vatMode` used the wrong type.

General:
- Copyright updated

## v1.4.0 (12 Dec 2018)

New features:
- Added the `Order::$distributionCenter` property
- Single customer addresses can now queried with the `getCustomerAddress`
- Added the `Order::$customer` property
- `.gitattributes` added to exclude test files in prod

Bug fixes:
- `The alternative email address is ignored because sendMode != 4` logger warning fixed
- Several type annotations fixed

General:
- Abandoned package `json-object-mapper` replaced by `data-model-mapper`
- Test coverage increased

## v1.3.0 (6 Nov 2018)

- Added the lookupBy parameter to the `getProduct()` call
- Added the properties `ShippingProviderId`, `ShippingProviderProductId`, `ShippingProviderName`, `ShippingProviderProductName` to the `getOrder()` resposne


## v1.2.0 (3 Oct 2018)

- sendMessage endpoint implemented ([PR #11](https://github.com/billbeeio/billbee-php-sdk/pull/11))
- serialNumber in OrderItem added and orderId parameter added in getEvents ([PR #12](https://github.com/billbeeio/billbee-php-sdk/pull/12))
- Added logger interface ([PR #13](https://github.com/billbeeio/billbee-php-sdk/pull/13))

## v1.1.5 (27 Aug 2018)

- Removed dev proxy from client ([PR #9](https://github.com/billbeeio/billbee-php-sdk/pull/9))

## v1.1.4 (23 Aug 2018)

- `articleTitleSource` and `excludeTags` arguments added to `getOrders()` ([PR #5](https://github.com/billbeeio/billbee-php-sdk/pull/5))
- `AutosubtractReservedAmount` parameter added to stock model
- Customer Endpoints implemented
- Links updated from `app01.billbee.de` to `app.billbee.io`
- Changelog added

### Internal Changes
- Code folding optimized
- Imports optimized

## v1.1.3 (20 Aug 2018)
- `/api/v1/products/custom-fields` endpoints added
- `/api/v1/webhooks` endpoints added
- `unrebatedTotalPrice` property added to `OrderItem`
- `customFields` property added to `Product`
- Tests optimized
- Typos / spelling fixed

## v1.1.2 (13 Apr 2018)
- Added a type check in the constructor of the stock model.  ([Issue #4](https://github.com/billbeeio/billbee-php-sdk/issues/4))

## v1.1.1 (30 Jan 2018)
- Proxy setting removed

## v1.1.0 (30 Jan 2018)
- Batch requests implemented

## v1.0.2 (30 Jan 2018)
- `patchOrder` and `getPatchableFields` method implemeted.
- Copyright updated
- `PartnerOrder.paidAt` property type changed from `bool` to `datetime`

## v1.0.1 (28 Nov 2017)
- TypeMismatch in OrderItemAttribute fixed ([Issue #2](https://github.com/billbeeio/billbee-php-sdk/issues/2))

## v1.0.0  - Initial Release (17 Oct 2017)
