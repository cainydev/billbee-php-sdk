<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Exception\AuthenticationException;
use BillbeeDe\BillbeeAPI\Exception\BillbeeException;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Exception\RateLimitException;
use BillbeeDe\BillbeeAPI\Exception\ServerException;
use BillbeeDe\BillbeeAPI\Exception\TransportException;
use BillbeeDe\BillbeeAPI\Exception\ValidationException;
use BillbeeDe\BillbeeAPI\Http\Request;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use BillbeeDe\BillbeeAPI\Http\Transport;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeSleeper;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(Transport::class)]
final class TransportTest extends TestCase
{
    private MockClient $client;
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->client = new MockClient();
        $this->factory = new Psr17Factory();
    }

    private function transport(?Config $config = null): Transport
    {
        return new Transport(
            $config ?? new Config('user', 'pass', 'the-api-key', requestsPerMinute: null),
            $this->client,
            $this->factory,
            $this->factory,
            sleeper: new FakeSleeper(),
            clock: new FakeClock(),
        );
    }

    /** A transport whose retry budget is one attempt, so status mapping is observed directly. */
    private function nonRetryingTransport(): Transport
    {
        return $this->transport(new Config(
            'user',
            'pass',
            'the-api-key',
            requestsPerMinute: null,
            retryPolicy: new RetryPolicy(maxAttempts: 1),
        ));
    }

    private function lastRequest(): RequestInterface
    {
        $request = $this->client->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);

        return $request;
    }

    #[Test]
    public function itSetsBasicAuthAndTheApiKeyHeader(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('GET', 'orders'));

        $request = $this->lastRequest();
        self::assertSame(
            'Basic ' . base64_encode('user:pass'),
            $request->getHeaderLine('Authorization'),
        );
        self::assertSame('the-api-key', $request->getHeaderLine('X-Billbee-Api-Key'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    #[Test]
    public function itAppliesTheConfiguredUserAgent(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $config = new Config('u', 'p', 'k', requestsPerMinute: null, userAgent: 'my-agent/9.9');
        $this->transport($config)->send(new Request('GET', 'orders'));

        self::assertSame('my-agent/9.9', $this->lastRequest()->getHeaderLine('User-Agent'));
    }

    #[Test]
    public function customHeadersOnTheRequestAreApplied(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(
            (new Request('GET', 'orders'))->withHeader('X-Custom', 'value'),
        );

        self::assertSame('value', $this->lastRequest()->getHeaderLine('X-Custom'));
    }

    #[Test]
    #[DataProvider('uriJoiningProvider')]
    public function itJoinsTheBaseUrlAndPathCorrectly(string $baseUrl, string $path, string $expected): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $config = new Config('u', 'p', 'k', baseUrl: $baseUrl, requestsPerMinute: null);
        $this->transport($config)->send(new Request('GET', $path));

        self::assertSame($expected, (string) $this->lastRequest()->getUri());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function uriJoiningProvider(): iterable
    {
        yield 'trailing slash on base, bare path' => [
            'https://api.billbee.io/api/v1/', 'orders', 'https://api.billbee.io/api/v1/orders',
        ];
        yield 'no trailing slash on base' => [
            'https://api.billbee.io/api/v1', 'orders', 'https://api.billbee.io/api/v1/orders',
        ];
        yield 'leading slash on path' => [
            'https://api.billbee.io/api/v1/', '/orders', 'https://api.billbee.io/api/v1/orders',
        ];
        yield 'both slashes' => [
            'https://api.billbee.io/api/v1', '/orders', 'https://api.billbee.io/api/v1/orders',
        ];
        yield 'nested path' => [
            'https://api.billbee.io/api/v1/', 'orders/123/history',
            'https://api.billbee.io/api/v1/orders/123/history',
        ];
    }

    #[Test]
    public function itBuildsASimpleQueryString(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('GET', 'orders', ['page' => 2, 'pageSize' => 50]));

        self::assertSame('page=2&pageSize=50', $this->lastRequest()->getUri()->getQuery());
    }

    #[Test]
    public function itBuildsRepeatedBracketedParamsForArrays(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('GET', 'orders', ['shopId' => [1, 2, 3]]));

        $query = urldecode($this->lastRequest()->getUri()->getQuery());
        self::assertSame('shopId[]=1&shopId[]=2&shopId[]=3', $query);
    }

    #[Test]
    public function itMixesScalarAndArrayParams(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('GET', 'orders', [
            'page' => 1,
            'orderStateId' => [2, 3],
        ]));

        $query = urldecode($this->lastRequest()->getUri()->getQuery());
        self::assertSame('page=1&orderStateId[]=2&orderStateId[]=3', $query);
    }

    #[Test]
    public function itDropsNullAndEmptyArrayParams(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('GET', 'orders', [
            'page' => 1,
            'nothing' => null,
            'empty' => [],
        ]));

        self::assertSame('page=1', $this->lastRequest()->getUri()->getQuery());
    }

    #[Test]
    public function itEncodesBooleansAsTrueAndFalse(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('GET', 'orders', ['flag' => true, 'other' => false]));

        self::assertSame('flag=true&other=false', $this->lastRequest()->getUri()->getQuery());
    }

    #[Test]
    public function itEncodesDatesAsIso8601(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $date = new \DateTimeImmutable('2024-03-01 12:00:00', new \DateTimeZone('UTC'));
        $this->transport()->send(new Request('GET', 'orders', ['minOrderDate' => $date]));

        $query = urldecode($this->lastRequest()->getUri()->getQuery());
        self::assertSame('minOrderDate=' . $date->format(DATE_ATOM), $query);
    }

    #[Test]
    public function itSendsABodyWithAJsonContentType(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(new Request('POST', 'orders', [], '{"Name":"test"}'));

        $request = $this->lastRequest();
        self::assertSame('{"Name":"test"}', (string) $request->getBody());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('POST', $request->getMethod());
    }

    #[Test]
    public function anExplicitContentTypeIsNotOverridden(): void
    {
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport()->send(
            (new Request('POST', 'x', [], 'raw'))->withHeader('Content-Type', 'text/plain'),
        );

        self::assertSame('text/plain', $this->lastRequest()->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function itReturnsTheResponseOnSuccess(): void
    {
        $this->client->addResponse(new Response(200, [], '{"Data":[]}'));

        $response = $this->transport()->send(new Request('GET', 'orders'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"Data":[]}', (string) $response->getBody());
    }

    /** @param class-string<BillbeeException> $expected */
    #[Test]
    #[DataProvider('statusMappingProvider')]
    public function itMapsStatusCodesToExceptions(int $status, string $expected): void
    {
        $this->client->addResponse(new Response($status, [], '{"ErrorMessage":"nope"}'));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail("status {$status} should have thrown");
        } catch (BillbeeException $e) {
            self::assertInstanceOf($expected, $e);
            self::assertSame($status, $e->statusCode);
            self::assertSame('{"ErrorMessage":"nope"}', $e->responseBody);
        }
    }

    /** @return iterable<string, array{int, class-string}> */
    public static function statusMappingProvider(): iterable
    {
        yield '401 -> Authentication' => [401, AuthenticationException::class];
        yield '403 -> Authentication' => [403, AuthenticationException::class];
        yield '404 -> NotFound' => [404, NotFoundException::class];
        yield '429 -> RateLimit' => [429, RateLimitException::class];
        yield '400 -> Validation' => [400, ValidationException::class];
        yield '422 -> Validation' => [422, ValidationException::class];
        yield '500 -> Server' => [500, ServerException::class];
        yield '502 -> Server' => [502, ServerException::class];
        yield '503 -> Server' => [503, ServerException::class];
        yield '418 -> Api' => [418, ApiException::class];
        yield '405 -> Api' => [405, ApiException::class];
    }

    #[Test]
    public function rateLimitExceptionCarriesRetryAfterSeconds(): void
    {
        $this->client->addResponse(new Response(429, ['Retry-After' => '30'], ''));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail('expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(30, $e->retryAfter);
        }
    }

    #[Test]
    public function rateLimitExceptionParsesAnHttpDateRetryAfter(): void
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T', time() + 60);
        $this->client->addResponse(new Response(429, ['Retry-After' => $date], ''));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail('expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertNotNull($e->retryAfter);
            self::assertEqualsWithDelta(60, $e->retryAfter, 2);
        }
    }

    #[Test]
    public function retryAfterIsNullWhenTheHeaderIsAbsent(): void
    {
        $this->client->addResponse(new Response(429, [], ''));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail('expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertNull($e->retryAfter);
        }
    }

    #[Test]
    public function validationExceptionExtractsFieldErrors(): void
    {
        $body = '{"Errors":{"Name":["is required","is too short"],"Sku":["must be unique"]}}';
        $this->client->addResponse(new Response(422, [], $body));

        try {
            $this->nonRetryingTransport()->send(new Request('POST', 'products', [], '{}'));
            self::fail('expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(
                ['Name' => ['is required', 'is too short'], 'Sku' => ['must be unique']],
                $e->errors,
            );
        }
    }

    #[Test]
    public function validationErrorsAreEmptyForAnUnparseableBody(): void
    {
        $this->client->addResponse(new Response(400, [], 'not json at all'));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail('expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame([], $e->errors);
        }
    }

    #[Test]
    public function itCapturesTheRequestIdHeader(): void
    {
        $this->client->addResponse(new Response(500, ['X-Request-Id' => 'req-abc-123'], ''));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail('expected a ServerException');
        } catch (ServerException $e) {
            self::assertSame('req-abc-123', $e->requestId);
        }
    }

    #[Test]
    public function itFallsBackToTheCorrelationIdHeader(): void
    {
        $this->client->addResponse(new Response(404, ['X-Correlation-Id' => 'corr-xyz'], ''));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders/1'));
            self::fail('expected a NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame('corr-xyz', $e->requestId);
        }
    }

    #[Test]
    public function requestIdIsNullWhenNoCorrelationHeaderIsPresent(): void
    {
        $this->client->addResponse(new Response(404, [], ''));

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders/1'));
            self::fail('expected a NotFoundException');
        } catch (NotFoundException $e) {
            self::assertNull($e->requestId);
        }
    }

    #[Test]
    public function itWrapsPsr18FailuresInATransportException(): void
    {
        $inner = new class ('dns failure') extends \RuntimeException implements
            \Psr\Http\Client\ClientExceptionInterface {};
        $this->client->addException($inner);

        try {
            $this->nonRetryingTransport()->send(new Request('GET', 'orders'));
            self::fail('expected a TransportException');
        } catch (TransportException $e) {
            self::assertSame($inner, $e->getPrevious());
            self::assertStringContainsString('dns failure', $e->getMessage());
        }
    }

    #[Test]
    public function theResponseBodyIsStillReadableAfterAnErrorIsRaised(): void
    {
        $this->client->addResponse(new Response(200, [], '{"Data":1}'));

        $response = $this->transport()->send(new Request('GET', 'orders'));

        self::assertSame('{"Data":1}', (string) $response->getBody());
    }

    #[Test]
    public function retriesHappenInsideTheTransport(): void
    {
        $this->client->addResponse(new Response(503, [], ''));
        $this->client->addResponse(new Response(200, [], '{"ok":true}'));

        $response = $this->transport()->send(new Request('GET', 'orders'));

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(2, $this->client->getRequests());
    }

    #[Test]
    public function buildQueryStringIsAvailableStandalone(): void
    {
        self::assertSame('', Transport::buildQueryString([]));
        self::assertSame('a=1', Transport::buildQueryString(['a' => 1]));
        self::assertSame(
            'shopId[]=1&shopId[]=2',
            urldecode(Transport::buildQueryString(['shopId' => [1, 2]])),
        );
    }
}
