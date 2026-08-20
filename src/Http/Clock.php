<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

/**
 * Tiny internal monotonic clock so pacing/retry logic is testable.
 *
 * Intentionally not psr/clock: that returns wall-clock DateTimeImmutable, which
 * can jump backwards (NTP) and would corrupt token-bucket accounting.
 */
interface Clock
{
    /** Monotonic seconds since an arbitrary epoch. */
    public function now(): float;
}
