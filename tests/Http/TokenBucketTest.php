<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Http\TokenBucket;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TokenBucket::class)]
final class TokenBucketTest extends TestCase
{
    #[Test]
    public function aFreshBucketLetsTheWholeBurstThroughImmediately(): void
    {
        $bucket = TokenBucket::perMinute(60, new FakeClock());

        for ($i = 0; $i < 60; $i++) {
            self::assertSame(0.0, $bucket->acquire(), "request {$i} should not wait");
        }
    }

    #[Test]
    public function itMakesTheCallerWaitOnceTheBurstIsExhausted(): void
    {
        $clock = new FakeClock();
        $bucket = TokenBucket::perMinute(60, $clock);

        for ($i = 0; $i < 60; $i++) {
            $bucket->acquire();
        }

        // 60/min = 1 token per second.
        self::assertEqualsWithDelta(1.0, $bucket->acquire(), 0.0001);
    }

    #[Test]
    public function waitsGrowForEachFurtherRequestInTheSameInstant(): void
    {
        $clock = new FakeClock();
        $bucket = TokenBucket::perMinute(60, $clock);

        for ($i = 0; $i < 60; $i++) {
            $bucket->acquire();
        }

        self::assertEqualsWithDelta(1.0, $bucket->acquire(), 0.0001);
        self::assertEqualsWithDelta(2.0, $bucket->acquire(), 0.0001);
        self::assertEqualsWithDelta(3.0, $bucket->acquire(), 0.0001);
    }

    #[Test]
    public function tokensRefillAsTheClockAdvances(): void
    {
        $clock = new FakeClock();
        $bucket = TokenBucket::perMinute(60, $clock);

        for ($i = 0; $i < 60; $i++) {
            $bucket->acquire();
        }

        self::assertEqualsWithDelta(0.0, $bucket->availableTokens(), 0.0001);

        $clock->advance(10.0);

        self::assertEqualsWithDelta(10.0, $bucket->availableTokens(), 0.0001);
        self::assertSame(0.0, $bucket->acquire());
    }

    #[Test]
    public function refillNeverExceedsCapacity(): void
    {
        $clock = new FakeClock();
        $bucket = TokenBucket::perMinute(60, $clock);

        $bucket->acquire();
        $clock->advance(3600.0);

        self::assertEqualsWithDelta(60.0, $bucket->availableTokens(), 0.0001);
    }

    #[Test]
    public function itPacesToTheConfiguredRateOverTime(): void
    {
        $clock = new FakeClock();
        $bucket = TokenBucket::perMinute(60, $clock);

        // Drain the burst, then simulate a steady stream honouring each wait.
        for ($i = 0; $i < 60; $i++) {
            $bucket->acquire();
        }

        $elapsed = 0.0;
        for ($i = 0; $i < 30; $i++) {
            $wait = $bucket->acquire();
            $clock->advance($wait);
            $elapsed += $wait;
        }

        // 30 requests at 1/s should take about 30 seconds.
        self::assertEqualsWithDelta(30.0, $elapsed, 0.5);
    }

    #[Test]
    public function aSlowerRateProducesProportionallyLongerWaits(): void
    {
        $clock = new FakeClock();
        $bucket = TokenBucket::perMinute(30, $clock);

        for ($i = 0; $i < 30; $i++) {
            self::assertSame(0.0, $bucket->acquire());
        }

        // 30/min = one token every 2 seconds.
        self::assertEqualsWithDelta(2.0, $bucket->acquire(), 0.0001);
    }
}
