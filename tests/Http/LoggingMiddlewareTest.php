<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Http\Middleware\LoggingMiddleware;
use BillbeeDe\BillbeeAPI\Http\Request as BillbeeRequest;
use BillbeeDe\BillbeeAPI\Http\Transport;
use BillbeeDe\Tests\BillbeeAPI\Support\CollectingLogger;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeSleeper;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Security-focused. v3 logged the entire Guzzle options array, leaking the Basic
 * auth pair and the API key into every debug record. These tests exist to make
 * that regression impossible to reintroduce unnoticed.
 */
#[CoversClass(LoggingMiddleware::class)]
final class LoggingMiddlewareTest extends TestCase
{
    private const string USERNAME = 'super-secret-user@example.com';
    private const string PASSWORD = 'p4ssw0rd-do-not-leak';
    private const string API_KEY = 'apikey-must-never-appear-in-logs';

    private function authorizationHeader(): string
    {
        return 'Basic ' . base64_encode(self::USERNAME . ':' . self::PASSWORD);
    }

    private function credentialedRequest(): RequestInterface
    {
        return (new Request('GET', 'https://api.billbee.io/api/v1/orders?page=1'))
            ->withHeader('Authorization', $this->authorizationHeader())
            ->withHeader('X-Billbee-Api-Key', self::API_KEY)
            ->withHeader('Accept', 'application/json');
    }

    /** @return list<string> Every secret that must never appear in a log record. */
    private function secrets(): array
    {
        return [
            self::PASSWORD,
            self::API_KEY,
            base64_encode(self::USERNAME . ':' . self::PASSWORD),
            $this->authorizationHeader(),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function loggedHeaders(CollectingLogger $logger, int $record = 0): array
    {
        $headers = $logger->records[$record]['context']['headers'] ?? null;
        self::assertIsArray($headers);

        /** @var array<string, list<string>> $headers */
        return $headers;
    }

    private function assertNoSecretsIn(CollectingLogger $logger): void
    {
        $dump = $logger->dump();

        foreach ($this->secrets() as $secret) {
            self::assertStringNotContainsString(
                $secret,
                $dump,
                'a credential leaked into the log output',
            );
        }
    }

    #[Test]
    public function itRedactsTheAuthorizationHeader(): void
    {
        $logger = new CollectingLogger();
        $middleware = new LoggingMiddleware($logger);

        $middleware->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200),
        );

        $this->assertNoSecretsIn($logger);

        self::assertSame([LoggingMiddleware::REDACTED], $this->loggedHeaders($logger)['Authorization']);
    }

    #[Test]
    public function itRedactsTheApiKeyHeader(): void
    {
        $logger = new CollectingLogger();

        (new LoggingMiddleware($logger))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200),
        );

        $this->assertNoSecretsIn($logger);

        self::assertSame([LoggingMiddleware::REDACTED], $this->loggedHeaders($logger)['X-Billbee-Api-Key']);
    }

    #[Test]
    public function itKeepsNonSensitiveHeadersReadable(): void
    {
        $logger = new CollectingLogger();

        (new LoggingMiddleware($logger))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200),
        );

        self::assertSame(['application/json'], $this->loggedHeaders($logger)['Accept']);
    }

    #[Test]
    #[DataProvider('sensitiveHeaderProvider')]
    public function itRedactsEverySensitiveHeaderRegardlessOfCasing(string $header): void
    {
        $logger = new CollectingLogger();
        $request = (new Request('GET', 'https://api.billbee.io/api/v1/x'))
            ->withHeader($header, 'TOP-SECRET-VALUE');

        (new LoggingMiddleware($logger))->process(
            $request,
            static fn (): ResponseInterface => new Response(200),
        );

        self::assertStringNotContainsString('TOP-SECRET-VALUE', $logger->dump());
    }

    /** @return iterable<string, array{string}> */
    public static function sensitiveHeaderProvider(): iterable
    {
        yield 'Authorization' => ['Authorization'];
        yield 'lower-case authorization' => ['authorization'];
        yield 'SCREAMING AUTHORIZATION' => ['AUTHORIZATION'];
        yield 'X-Billbee-Api-Key' => ['X-Billbee-Api-Key'];
        yield 'lower-case api key' => ['x-billbee-api-key'];
        yield 'mixed case api key' => ['X-BILLBEE-API-KEY'];
        yield 'Proxy-Authorization' => ['Proxy-Authorization'];
        yield 'Cookie' => ['Cookie'];
        yield 'X-Api-Key' => ['X-Api-Key'];
    }

    #[Test]
    public function itRedactsSensitiveResponseHeadersToo(): void
    {
        $logger = new CollectingLogger();
        $response = (new Response(200))->withHeader('Set-Cookie', 'session=SECRET-SESSION-VALUE');

        (new LoggingMiddleware($logger))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => $response,
        );

        self::assertStringNotContainsString('SECRET-SESSION-VALUE', $logger->dump());
    }

    #[Test]
    public function itNeverLogsTheRequestBodyEvenWhenItHoldsCredentials(): void
    {
        $logger = new CollectingLogger();
        $request = (new Request(
            'POST',
            'https://api.billbee.io/api/v1/automaticprovisioning/createaccount',
            [],
            '{"Password":"BODY-SECRET-VALUE"}',
        ))->withHeader('Authorization', $this->authorizationHeader());

        (new LoggingMiddleware($logger, logResponseBodies: true))->process(
            $request,
            static fn (): ResponseInterface => new Response(200),
        );

        self::assertStringNotContainsString('BODY-SECRET-VALUE', $logger->dump());
        $this->assertNoSecretsIn($logger);
    }

    #[Test]
    public function itStripsUserInfoFromTheLoggedUri(): void
    {
        $logger = new CollectingLogger();
        $request = new Request(
            'GET',
            'https://' . rawurlencode(self::USERNAME) . ':' . self::PASSWORD . '@api.billbee.io/api/v1/orders',
        );

        (new LoggingMiddleware($logger))->process(
            $request,
            static fn (): ResponseInterface => new Response(200),
        );

        $this->assertNoSecretsIn($logger);
        self::assertStringNotContainsString('@api.billbee.io', $logger->dump());
    }

    #[Test]
    public function responseBodiesAreOmittedByDefault(): void
    {
        $logger = new CollectingLogger();

        (new LoggingMiddleware($logger))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200, [], '{"Data":"PAYLOAD-MARKER"}'),
        );

        self::assertStringNotContainsString('PAYLOAD-MARKER', $logger->dump());
        self::assertArrayNotHasKey('body', $logger->records[1]['context']);
    }

    #[Test]
    public function responseBodiesAreLoggedWhenExplicitlyEnabled(): void
    {
        $logger = new CollectingLogger();

        (new LoggingMiddleware($logger, logResponseBodies: true))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200, [], '{"Data":"PAYLOAD-MARKER"}'),
        );

        self::assertSame('{"Data":"PAYLOAD-MARKER"}', $logger->records[1]['context']['body']);
    }

    #[Test]
    public function loggingTheBodyLeavesTheStreamReadableDownstream(): void
    {
        $logger = new CollectingLogger();

        $response = (new LoggingMiddleware($logger, logResponseBodies: true))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200, [], '{"Data":1}'),
        );

        self::assertSame('{"Data":1}', (string) $response->getBody());
    }

    #[Test]
    public function itLogsErrorStatusesAtWarningLevel(): void
    {
        $logger = new CollectingLogger();

        (new LoggingMiddleware($logger))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(500),
        );

        self::assertSame('warning', $logger->records[1]['level']);
    }

    #[Test]
    public function itLogsSuccessAtDebugLevel(): void
    {
        $logger = new CollectingLogger();

        (new LoggingMiddleware($logger))->process(
            $this->credentialedRequest(),
            static fn (): ResponseInterface => new Response(200),
        );

        self::assertSame('debug', $logger->records[1]['level']);
    }

    #[Test]
    public function itLogsAndRethrowsTransportFailuresWithoutLeaking(): void
    {
        $logger = new CollectingLogger();
        $exception = new class ('network down') extends \RuntimeException implements
            \Psr\Http\Client\ClientExceptionInterface {};

        try {
            (new LoggingMiddleware($logger))->process(
                $this->credentialedRequest(),
                static fn (): ResponseInterface => throw $exception,
            );
            self::fail('the exception should have propagated');
        } catch (\RuntimeException $e) {
            self::assertSame($exception, $e);
        }

        self::assertSame('error', $logger->records[1]['level']);
        $this->assertNoSecretsIn($logger);
    }

    /**
     * End-to-end guard: a real Transport, with real credentials, logging enabled,
     * must not leak anything through the full middleware stack.
     */
    #[Test]
    public function aFullTransportRoundTripLeaksNothing(): void
    {
        $logger = new CollectingLogger();
        $config = new Config(
            username: self::USERNAME,
            apiPassword: self::PASSWORD,
            apiKey: self::API_KEY,
            requestsPerMinute: null,
            logRequests: true,
            logResponseBodies: true,
            logger: $logger,
        );

        $factory = new Psr17Factory();
        $client = new MockClient();
        $client->addResponse(new Response(200, [], '{"Data":[],"ErrorCode":0}'));

        $transport = new Transport(
            $config,
            $client,
            $factory,
            $factory,
            sleeper: new FakeSleeper(),
            clock: new FakeClock(),
        );

        $transport->send(new BillbeeRequest('GET', 'orders', ['page' => 1]));

        self::assertNotSame([], $logger->records, 'logging must actually have happened');
        $this->assertNoSecretsIn($logger);
        self::assertStringNotContainsString(self::USERNAME, $logger->dump());
    }
}
