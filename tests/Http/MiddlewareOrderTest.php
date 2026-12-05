<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Exception\RateLimitException;
use BillbeeDe\BillbeeAPI\Http\RateLimiter;
use BillbeeDe\BillbeeAPI\Http\Request;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use BillbeeDe\BillbeeAPI\Http\Transport;
use BillbeeDe\Tests\BillbeeAPI\Support\CollectingLogger;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeSleeper;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end checks of Transport::defaultStack() ordering: retries must pass
 * through pacing and logging on every attempt, not just the first.
 */
#[CoversClass(Transport::class)]
final class MiddlewareOrderTest extends TestCase
{
    private MockClient $client;
    private FakeSleeper $sleeper;
    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->client = new MockClient();
        $this->clock = new FakeClock();
        $this->sleeper = new FakeSleeper();
        $this->sleeper->bindClock($this->clock);
    }

    private function transport(Config $config): Transport
    {
        $factory = new Psr17Factory();

        return new Transport($config, $this->client, $factory, $factory, sleeper: $this->sleeper, clock: $this->clock);
    }

    #[Test]
    public function everyRetryAttemptIsLogged(): void
    {
        $logger = new CollectingLogger();
        $this->client->addResponse(new Response(503));
        $this->client->addResponse(new Response(503));
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport(new Config(
            'u', 'p', 'k',
            retryPolicy: new RetryPolicy(maxAttempts: 3, jitter: false),
            requestsPerMinute: null,
            logRequests: true,
            logger: $logger,
        ))->send(new Request('GET', 'orders'));

        $requests = array_filter($logger->records, static fn (array $r): bool => $r['message'] === 'Billbee request');
        self::assertCount(3, $requests, 'each of the three attempts must be logged');
        self::assertCount(3, $this->client->getRequests());
    }

    #[Test]
    public function everyRetryAttemptSpendsARateLimitToken(): void
    {
        $limiter = new class () implements RateLimiter {
            public int $acquired = 0;

            public function acquire(): float
            {
                ++$this->acquired;

                return 0.0;
            }
        };

        $this->client->addResponse(new Response(503));
        $this->client->addResponse(new Response(503));
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport(new Config(
            'u', 'p', 'k',
            retryPolicy: new RetryPolicy(maxAttempts: 3, jitter: false),
            rateLimiter: $limiter,
        ))->send(new Request('GET', 'orders'));

        self::assertSame(3, $limiter->acquired);
    }

    #[Test]
    public function aRetryWaitsForTheTokenBucketToRefill(): void
    {
        // 1 request/minute: the retry must wait ~60s for a token, not go out at once.
        $this->client->addResponse(new Response(503));
        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport(new Config(
            'u', 'p', 'k',
            retryPolicy: new RetryPolicy(maxAttempts: 2, baseDelay: 0.0, jitter: false),
            requestsPerMinute: 1,
        ))->send(new Request('GET', 'orders'));

        self::assertEqualsWithDelta(60.0, $this->sleeper->total(), 0.001);
    }

    #[Test]
    public function aCustomRateLimiterReplacesTheDefaultBucket(): void
    {
        $limiter = new class () implements RateLimiter {
            public function acquire(): float
            {
                return 7.0;
            }
        };

        $this->client->addResponse(new Response(200, [], '{}'));

        $this->transport(new Config('u', 'p', 'k', requestsPerMinute: 1, rateLimiter: $limiter))
            ->send(new Request('GET', 'orders'));

        self::assertSame([7.0], $this->sleeper->sleeps);
    }

    #[Test]
    public function retryPolicyNoneThrowsOnTheFirst429WithoutSleeping(): void
    {
        $this->client->addResponse(new Response(429, ['Retry-After' => '12']));

        try {
            $this->transport(new Config('u', 'p', 'k', retryPolicy: RetryPolicy::none(), requestsPerMinute: null))
                ->send(new Request('POST', 'products/updatestock', [], '{}'));
            self::fail('expected RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(12, $e->retryAfter);
        }

        self::assertSame([], $this->sleeper->sleeps);
        self::assertCount(1, $this->client->getRequests());
    }
}
