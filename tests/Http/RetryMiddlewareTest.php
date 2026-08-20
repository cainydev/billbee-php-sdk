<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Http\Middleware\RetryMiddleware;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeSleeper;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(RetryMiddleware::class)]
final class RetryMiddlewareTest extends TestCase
{
    private FakeSleeper $sleeper;
    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->sleeper = new FakeSleeper();
        $this->clock = new FakeClock();
    }

    private function middleware(?RetryPolicy $policy = null): RetryMiddleware
    {
        return new RetryMiddleware($policy ?? new RetryPolicy(), $this->sleeper, $this->clock);
    }

    /**
     * @param list<ResponseInterface|\Throwable> $script
     * @param-out int $calls
     */
    private function handler(array $script, ?int &$calls = null): callable
    {
        $calls = 0;

        return static function (RequestInterface $request) use ($script, &$calls): ResponseInterface {
            $step = $script[$calls] ?? throw new \LogicException('handler called more often than scripted');
            ++$calls;

            if ($step instanceof \Throwable) {
                throw $step;
            }

            return $step;
        };
    }

    private function networkException(): ClientExceptionInterface
    {
        return new class ('connection reset') extends \RuntimeException implements
            NetworkExceptionInterface {
            public function getRequest(): RequestInterface
            {
                return new Request('GET', 'https://example.test');
            }
        };
    }

    private function preSendException(): ClientExceptionInterface
    {
        return new class ('malformed request, never sent') extends \RuntimeException implements
            RequestExceptionInterface {
            public function getRequest(): RequestInterface
            {
                return new Request('POST', 'https://example.test');
            }
        };
    }

    #[Test]
    public function itReturnsImmediatelyOnSuccess(): void
    {
        $handler = $this->handler([new Response(200)], $calls);

        $response = $this->middleware()->process(new Request('GET', 'https://example.test'), $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, $calls);
        self::assertSame([], $this->sleeper->sleeps);
    }

    #[Test]
    public function itRetriesThenSucceeds(): void
    {
        $handler = $this->handler([new Response(503), new Response(200)], $calls);

        $response = $this->middleware()->process(new Request('GET', 'https://example.test'), $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $calls, 'exactly one retry');
        self::assertCount(1, $this->sleeper->sleeps);
    }

    #[Test]
    public function itExhaustsMaxAttemptsAndReturnsTheLastFailure(): void
    {
        $policy = new RetryPolicy(maxAttempts: 3);
        $handler = $this->handler(
            [new Response(500), new Response(500), new Response(500)],
            $calls,
        );

        $response = $this->middleware($policy)->process(
            new Request('GET', 'https://example.test'),
            $handler,
        );

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(3, $calls, 'maxAttempts counts total attempts');
        self::assertCount(2, $this->sleeper->sleeps, 'one sleep fewer than attempts');
    }

    #[Test]
    public function itRethrowsWhenConnectionErrorsExhaustTheBudget(): void
    {
        $policy = new RetryPolicy(maxAttempts: 3);
        $error = $this->networkException();
        $handler = $this->handler([$error, $error, $error], $calls);

        $this->expectException(ClientExceptionInterface::class);

        try {
            $this->middleware($policy)->process(new Request('GET', 'https://example.test'), $handler);
        } finally {
            self::assertSame(3, $calls);
        }
    }

    #[Test]
    public function itRecoversFromATransientConnectionError(): void
    {
        $handler = $this->handler([$this->networkException(), new Response(200)], $calls);

        $response = $this->middleware()->process(new Request('GET', 'https://example.test'), $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $calls);
    }

    #[Test]
    #[DataProvider('attemptCountProvider')]
    public function theTotalAttemptCountIsExact(int $maxAttempts, int $expectedCalls): void
    {
        $policy = new RetryPolicy(maxAttempts: $maxAttempts);
        $script = array_fill(0, $expectedCalls, new Response(500));
        $handler = $this->handler($script, $calls);

        $this->middleware($policy)->process(new Request('GET', 'https://example.test'), $handler);

        self::assertSame($expectedCalls, $calls);
        self::assertCount($expectedCalls - 1, $this->sleeper->sleeps);
    }

    /** @return iterable<string, array{int, int}> */
    public static function attemptCountProvider(): iterable
    {
        yield 'no retries' => [1, 1];
        yield 'one retry' => [2, 2];
        yield 'default three' => [3, 3];
        yield 'five attempts' => [5, 5];
    }

    #[Test]
    public function retryAfterInSecondsWinsOverComputedBackoff(): void
    {
        $policy = new RetryPolicy(baseDelay: 0.5, jitter: true);
        $handler = $this->handler(
            [new Response(429, ['Retry-After' => '42']), new Response(200)],
            $calls,
        );

        $this->middleware($policy)->process(new Request('GET', 'https://example.test'), $handler);

        self::assertSame([42.0], $this->sleeper->sleeps);
    }

    #[Test]
    public function retryAfterAsAnHttpDateIsHonoured(): void
    {
        // Pin "now" through the injected clock so the date maths is deterministic.
        $now = 1_700_000_000;
        $this->clock->set((float) $now);
        $date = gmdate('D, d M Y H:i:s \G\M\T', $now + 90);

        $handler = $this->handler(
            [new Response(503, ['Retry-After' => $date]), new Response(200)],
            $calls,
        );

        $this->middleware(new RetryPolicy(jitter: false))->process(
            new Request('GET', 'https://example.test'),
            $handler,
        );

        self::assertCount(1, $this->sleeper->sleeps);
        self::assertEqualsWithDelta(90.0, $this->sleeper->sleeps[0], 1.0);
    }

    #[Test]
    public function anHttpDateInThePastYieldsNoDelay(): void
    {
        $now = 1_700_000_000;
        $this->clock->set((float) $now);
        $date = gmdate('D, d M Y H:i:s \G\M\T', $now - 500);

        $handler = $this->handler(
            [new Response(503, ['Retry-After' => $date]), new Response(200)],
            $calls,
        );

        $this->middleware(new RetryPolicy(jitter: false))->process(
            new Request('GET', 'https://example.test'),
            $handler,
        );

        self::assertSame([0.0], $this->sleeper->sleeps);
    }

    #[Test]
    public function anUnparseableRetryAfterFallsBackToBackoff(): void
    {
        $handler = $this->handler(
            [new Response(503, ['Retry-After' => 'not-a-date']), new Response(200)],
            $calls,
        );

        $this->middleware(new RetryPolicy(baseDelay: 0.5, jitter: false))->process(
            new Request('GET', 'https://example.test'),
            $handler,
        );

        self::assertSame([0.5], $this->sleeper->sleeps);
    }

    #[Test]
    public function postIsNotRetriedOnAServerError(): void
    {
        $handler = $this->handler([new Response(500)], $calls);

        $response = $this->middleware()->process(
            new Request('POST', 'https://example.test/orders'),
            $handler,
        );

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(1, $calls, 'POST must not be replayed after a 500');
        self::assertSame([], $this->sleeper->sleeps);
    }

    #[Test]
    public function patchIsNotRetriedOnAServerError(): void
    {
        $handler = $this->handler([new Response(502)], $calls);

        $this->middleware()->process(new Request('PATCH', 'https://example.test/orders/1'), $handler);

        self::assertSame(1, $calls);
    }

    #[Test]
    public function postIsRetriedOnRateLimiting(): void
    {
        $handler = $this->handler(
            [new Response(429, ['Retry-After' => '1']), new Response(201)],
            $calls,
        );

        $response = $this->middleware()->process(
            new Request('POST', 'https://example.test/orders'),
            $handler,
        );

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(2, $calls, '429 proves the request was not processed');
    }

    #[Test]
    public function patchIsRetriedOnRateLimiting(): void
    {
        $handler = $this->handler([new Response(429), new Response(200)], $calls);

        $this->middleware()->process(new Request('PATCH', 'https://example.test/x'), $handler);

        self::assertSame(2, $calls);
    }

    #[Test]
    public function postIsNotRetriedAfterANetworkErrorThatMayHaveBeenDelivered(): void
    {
        $handler = $this->handler([$this->networkException()], $calls);

        $this->expectException(ClientExceptionInterface::class);

        try {
            $this->middleware()->process(new Request('POST', 'https://example.test/orders'), $handler);
        } finally {
            self::assertSame(1, $calls, 'a possibly-delivered POST must not be duplicated');
        }
    }

    #[Test]
    public function postIsRetriedAfterAPurePreSendFailure(): void
    {
        $handler = $this->handler([$this->preSendException(), new Response(201)], $calls);

        $response = $this->middleware()->process(
            new Request('POST', 'https://example.test/orders'),
            $handler,
        );

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(2, $calls);
    }

    #[Test]
    #[DataProvider('idempotentMethodProvider')]
    public function idempotentMethodsRetryFreely(string $method): void
    {
        $handler = $this->handler([new Response(500), new Response(200)], $calls);

        $response = $this->middleware()->process(new Request($method, 'https://example.test'), $handler);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $calls);
    }

    /** @return iterable<string, array{string}> */
    public static function idempotentMethodProvider(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'PUT' => ['PUT'];
        yield 'DELETE' => ['DELETE'];
        yield 'HEAD' => ['HEAD'];
    }

    #[Test]
    public function itDoesNotRetryClientErrorsThatWillNeverSucceed(): void
    {
        foreach ([400, 401, 403, 404, 422] as $status) {
            $this->sleeper = new FakeSleeper();
            $handler = $this->handler([new Response($status)], $calls);

            $this->middleware()->process(new Request('GET', 'https://example.test'), $handler);

            self::assertSame(1, $calls, "status {$status} must not be retried");
        }
    }

    #[Test]
    public function everyDelayStaysWithinTheJitterCeiling(): void
    {
        $policy = new RetryPolicy(maxAttempts: 4, baseDelay: 1.0, multiplier: 2.0, jitter: true);
        $plain = new RetryPolicy(maxAttempts: 4, baseDelay: 1.0, multiplier: 2.0, jitter: false);

        $handler = $this->handler(array_fill(0, 4, new Response(500)), $calls);

        $this->middleware($policy)->process(new Request('GET', 'https://example.test'), $handler);

        self::assertCount(3, $this->sleeper->sleeps);

        foreach ($this->sleeper->sleeps as $i => $delay) {
            $ceiling = $plain->delayFor($i + 1);
            self::assertGreaterThanOrEqual(0.0, $delay);
            self::assertLessThanOrEqual($ceiling, $delay);
        }
    }

    #[Test]
    public function itRewindsASeekableBodyBeforeEachReplay(): void
    {
        $seen = [];
        $request = new Request('PUT', 'https://example.test/x', [], '{"a":1}');

        $handler = static function (RequestInterface $r) use (&$seen): ResponseInterface {
            $seen[] = (string) $r->getBody();

            return count($seen) < 2 ? new Response(500) : new Response(200);
        };

        $this->middleware()->process($request, $handler);

        self::assertSame(['{"a":1}', '{"a":1}'], $seen, 'the body must be replayable');
    }
}
