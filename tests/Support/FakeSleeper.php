<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Support;

use BillbeeDe\BillbeeAPI\Http\Sleeper;

/**
 * Records requested sleeps instead of performing them, so retry/pacing tests are
 * instant and can assert on the exact durations.
 */
final class FakeSleeper implements Sleeper
{
    /** @var list<float> */
    public array $sleeps = [];

    private ?FakeClock $clock = null;

    /** Optionally advance a FakeClock by the slept amount. */
    public function bindClock(FakeClock $clock): void
    {
        $this->clock = $clock;
    }

    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
        $this->clock?->advance($seconds);
    }

    public function total(): float
    {
        return array_sum($this->sleeps);
    }

    public function count(): int
    {
        return count($this->sleeps);
    }
}
