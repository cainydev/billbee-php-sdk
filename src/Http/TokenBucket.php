<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

/**
 * Continuously-refilling token bucket used to pace requests client-side so the
 * API's 429 responses become rare rather than routine.
 *
 * Not readonly: the token count and refill timestamp are the whole point.
 */
final class TokenBucket implements RateLimiter
{
    private float $tokens;

    private float $lastRefill;

    private readonly float $refillPerSecond;

    /**
     * @param float $capacity Maximum burst size, also the per-minute allowance.
     */
    public function __construct(
        private readonly float $capacity,
        private readonly Clock $clock,
        ?float $refillPerSecond = null,
    ) {
        $this->tokens = $capacity;
        $this->refillPerSecond = $refillPerSecond ?? $capacity / 60.0;
        $this->lastRefill = $clock->now();
    }

    public static function perMinute(int $requestsPerMinute, Clock $clock): self
    {
        return new self((float) $requestsPerMinute, $clock);
    }

    /**
     * Consume one token, returning the number of seconds the caller must wait
     * before the request may proceed. Zero means "go now".
     *
     * The token is spent the moment it is promised, so concurrent callers each
     * wait for a different one.
     */
    public function acquire(): float
    {
        $this->refill();

        if ($this->tokens >= 1.0) {
            $this->tokens -= 1.0;

            return 0.0;
        }

        $deficit = 1.0 - $this->tokens;
        $wait = $deficit / $this->refillPerSecond;

        $this->tokens -= 1.0;

        return $wait;
    }

    public function availableTokens(): float
    {
        $this->refill();

        return $this->tokens;
    }

    private function refill(): void
    {
        $now = $this->clock->now();
        $elapsed = $now - $this->lastRefill;
        $this->lastRefill = $now;

        if ($elapsed <= 0.0) {
            return;
        }

        $this->tokens = min($this->capacity, $this->tokens + $elapsed * $this->refillPerSecond);
    }
}
