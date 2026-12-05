<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

/**
 * Client-side request pacing. The default TokenBucket is per process; implement
 * this to share one budget across queue workers or Octane workers, for example
 * with a Redis-backed limiter.
 *
 * An implementation that would rather fail fast than wait may throw from
 * acquire() (e.g. a RateLimitException) instead of returning a delay.
 */
interface RateLimiter
{
    /**
     * Reserve one request slot and return how many seconds the caller must
     * wait before sending it. Zero means "go now".
     */
    public function acquire(): float;
}
