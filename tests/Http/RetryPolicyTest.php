<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RetryPolicy::class)]
final class RetryPolicyTest extends TestCase
{
    #[Test]
    public function itStopsOnceMaxAttemptsIsReached(): void
    {
        $policy = new RetryPolicy(maxAttempts: 3);

        self::assertTrue($policy->shouldRetry(1, 500, null));
        self::assertTrue($policy->shouldRetry(2, 500, null));
        self::assertFalse($policy->shouldRetry(3, 500, null), 'maxAttempts is total attempts');
    }

    #[Test]
    #[DataProvider('retryableStatusProvider')]
    public function itRetriesTheConfiguredStatusCodes(int $status, bool $expected): void
    {
        self::assertSame($expected, (new RetryPolicy())->shouldRetry(1, $status, null));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function retryableStatusProvider(): iterable
    {
        yield '429 rate limited' => [429, true];
        yield '500 server error' => [500, true];
        yield '502 bad gateway' => [502, true];
        yield '503 unavailable' => [503, true];
        yield '504 timeout' => [504, true];
        yield '400 bad request' => [400, false];
        yield '401 unauthorized' => [401, false];
        yield '404 not found' => [404, false];
        yield '200 success' => [200, false];
    }

    #[Test]
    public function itRetriesAConnectionErrorWithNoStatus(): void
    {
        self::assertTrue((new RetryPolicy())->shouldRetry(1, null, new RuntimeException('boom')));
    }

    #[Test]
    public function itDoesNotRetryWhenThereIsNeitherStatusNorError(): void
    {
        self::assertFalse((new RetryPolicy())->shouldRetry(1, null, null));
    }

    #[Test]
    public function retryAfterAlwaysBeatsComputedBackoff(): void
    {
        $policy = new RetryPolicy(baseDelay: 0.5, maxDelay: 30.0);

        self::assertSame(120.0, $policy->delayFor(1, 120));
        self::assertSame(7.0, $policy->delayFor(5, 7), 'even when smaller than the backoff');
    }

    #[Test]
    public function aNegativeRetryAfterIsClampedToZero(): void
    {
        self::assertSame(0.0, (new RetryPolicy())->delayFor(1, -5));
    }

    #[Test]
    public function backoffGrowsExponentiallyWithoutJitter(): void
    {
        $policy = new RetryPolicy(baseDelay: 0.5, multiplier: 2.0, jitter: false);

        self::assertSame(0.5, $policy->delayFor(1));
        self::assertSame(1.0, $policy->delayFor(2));
        self::assertSame(2.0, $policy->delayFor(3));
        self::assertSame(4.0, $policy->delayFor(4));
    }

    #[Test]
    public function backoffIsCappedAtMaxDelay(): void
    {
        $policy = new RetryPolicy(baseDelay: 1.0, maxDelay: 5.0, multiplier: 10.0, jitter: false);

        self::assertSame(5.0, $policy->delayFor(4));
    }

    #[Test]
    public function fullJitterStaysWithinZeroAndTheComputedBackoff(): void
    {
        $jittered = new RetryPolicy(baseDelay: 1.0, multiplier: 2.0, jitter: true);
        $plain = new RetryPolicy(baseDelay: 1.0, multiplier: 2.0, jitter: false);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $ceiling = $plain->delayFor($attempt);

            for ($i = 0; $i < 200; $i++) {
                $delay = $jittered->delayFor($attempt);

                self::assertGreaterThanOrEqual(0.0, $delay);
                self::assertLessThanOrEqual($ceiling, $delay);
            }
        }
    }

    #[Test]
    public function jitterActuallyVariesTheDelay(): void
    {
        $policy = new RetryPolicy(baseDelay: 10.0, jitter: true);

        $delays = [];
        for ($i = 0; $i < 50; $i++) {
            $delays[] = $policy->delayFor(3);
        }

        self::assertGreaterThan(1, count(array_unique($delays)), 'full jitter must not be constant');
    }

    #[Test]
    public function noneNeverRetries(): void
    {
        $policy = RetryPolicy::none();

        self::assertSame(1, $policy->maxAttempts);
        self::assertFalse($policy->shouldRetry(1, 429, null));
        self::assertFalse($policy->shouldRetry(1, null, new RuntimeException('network')));
    }
}
