<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

interface Sleeper
{
    /** @param float $seconds Non-negative duration to pause for. */
    public function sleep(float $seconds): void;
}
