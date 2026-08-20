<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Http\Middleware\RateLimitMiddleware;
use BillbeeDe\BillbeeAPI\Http\TokenBucket;
use BillbeeDe\BillbeeAPI\Http\Transport;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeSleeper;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(RateLimitMiddleware::class)]
final class RateLimitMiddlewareTest extends TestCase
{
    private function handler(): callable
    {
        return static fn (RequestInterface $r): ResponseInterface => new Response(200);
    }

    #[Test]
    public function itDoesNotSleepWhileTokensRemain(): void
    {
        $clock = new FakeClock();
        $sleeper = new FakeSleeper();
        $middleware = new RateLimitMiddleware(TokenBucket::perMinute(60, $clock), $sleeper);

        for ($i = 0; $i < 60; $i++) {
            $middleware->process(new Request('GET', 'https://example.test/x'), $this->handler());
        }

        self::assertSame([], $sleeper->sleeps);
    }

    #[Test]
    public function itSleepsOnceTheBucketIsDrained(): void
    {
        $clock = new FakeClock();
        $sleeper = new FakeSleeper();
        $sleeper->bindClock($clock);
        $middleware = new RateLimitMiddleware(TokenBucket::perMinute(60, $clock), $sleeper);

        for ($i = 0; $i < 61; $i++) {
            $middleware->process(new Request('GET', 'https://example.test/x'), $this->handler());
        }

        self::assertCount(1, $sleeper->sleeps);
        self::assertEqualsWithDelta(1.0, $sleeper->sleeps[0], 0.0001);
    }

    #[Test]
    public function itStillForwardsTheRequestUnchanged(): void
    {
        $clock = new FakeClock();
        $middleware = new RateLimitMiddleware(TokenBucket::perMinute(1, $clock), new FakeSleeper());

        $seen = null;
        $middleware->process(
            new Request('GET', 'https://example.test/orders'),
            static function (RequestInterface $r) use (&$seen): ResponseInterface {
                $seen = $r;

                return new Response(204);
            },
        );

        self::assertInstanceOf(RequestInterface::class, $seen);
        self::assertSame('https://example.test/orders', (string) $seen->getUri());
    }

    #[Test]
    public function pacingIsDisabledEntirelyWhenRequestsPerMinuteIsNull(): void
    {
        $config = new Config('u', 'p', 'k', requestsPerMinute: null);
        $stack = Transport::defaultStack($config, new FakeSleeper(), new FakeClock());

        $reflected = new \ReflectionObject($stack);
        $property = $reflected->getProperty('middleware');
        /** @var list<object> $middleware */
        $middleware = $property->getValue($stack);

        foreach ($middleware as $item) {
            self::assertNotInstanceOf(RateLimitMiddleware::class, $item);
        }
    }

    #[Test]
    public function pacingIsPresentWhenRequestsPerMinuteIsSet(): void
    {
        $config = new Config('u', 'p', 'k', requestsPerMinute: 10);
        $stack = Transport::defaultStack($config, new FakeSleeper(), new FakeClock());

        $reflected = new \ReflectionObject($stack);
        /** @var list<object> $middleware */
        $middleware = $reflected->getProperty('middleware')->getValue($stack);

        $found = false;
        foreach ($middleware as $item) {
            $found = $found || $item instanceof RateLimitMiddleware;
        }

        self::assertTrue($found);
    }
}
