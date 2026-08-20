<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

final class SystemClock implements Clock
{
    public function now(): float
    {
        return (float) hrtime(true) / 1_000_000_000.0;
    }
}
