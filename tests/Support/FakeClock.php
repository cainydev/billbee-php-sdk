<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Support;

use BillbeeDe\BillbeeAPI\Http\Clock;

final class FakeClock implements Clock
{
    public function __construct(
        private float $time = 0.0,
    ) {
    }

    public function now(): float
    {
        return $this->time;
    }

    public function advance(float $seconds): void
    {
        $this->time += $seconds;
    }

    public function set(float $time): void
    {
        $this->time = $time;
    }
}
