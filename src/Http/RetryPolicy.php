<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

use Throwable;

final readonly class RetryPolicy
{
    /**
     * @param int $maxAttempts Total attempts including the first, not retries.
     * @param list<int> $retryStatusCodes
     */
    public function __construct(
        public int $maxAttempts = 3,
        public float $baseDelay = 0.5,
        public float $maxDelay = 30.0,
        public float $multiplier = 2.0,
        public bool $jitter = true,
        public array $retryStatusCodes = [429, 500, 502, 503, 504],
    ) {
    }

    /**
     * A single attempt, never retried. Use it where blocking in sleep() is
     * unwanted, such as queue workers: a 429 surfaces at once as a
     * RateLimitException whose retryAfter can drive the job's release delay.
     */
    public static function none(): self
    {
        return new self(maxAttempts: 1);
    }

    /**
     * A null $statusCode means nothing reached the server, so the request is
     * safe to repeat whenever it failed with a throwable.
     *
     * @param int $attempt 1-based number of the attempt that just failed.
     */
    public function shouldRetry(int $attempt, ?int $statusCode, ?Throwable $e): bool
    {
        if ($attempt >= $this->maxAttempts) {
            return false;
        }

        if ($statusCode === null) {
            return $e !== null;
        }

        return in_array($statusCode, $this->retryStatusCodes, true);
    }

    /**
     * Exponential backoff with full jitter. A server-supplied Retry-After always wins.
     *
     * @param int $attempt 1-based number of the attempt that just failed.
     */
    public function delayFor(int $attempt, ?int $retryAfter = null): float
    {
        if ($retryAfter !== null) {
            return (float) max(0, $retryAfter);
        }

        $exponent = max(0, $attempt - 1);
        $computed = $this->baseDelay * ($this->multiplier ** $exponent);
        $computed = min($computed, $this->maxDelay);

        if ($computed <= 0.0) {
            return 0.0;
        }

        if (!$this->jitter) {
            return $computed;
        }

        return $computed * (random_int(0, PHP_INT_MAX) / PHP_INT_MAX);
    }
}
