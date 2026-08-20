<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Support;

/**
 * Mutable ordered log, used instead of by-reference arrays so middleware
 * ordering assertions stay readable and statically analysable.
 */
final class CallLog
{
    /** @var list<string> */
    private array $entries = [];

    public function record(string $entry): void
    {
        $this->entries[] = $entry;
    }

    /** @return list<string> */
    public function entries(): array
    {
        return $this->entries;
    }
}
