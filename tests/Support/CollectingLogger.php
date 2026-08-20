<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Support;

use Psr\Log\AbstractLogger;

/**
 * PSR-3 logger that captures every record so tests can assert on what was — and
 * more importantly was NOT — written.
 */
final class CollectingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public array $records = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => is_string($level) ? $level : get_debug_type($level),
            'message' => (string) $message,
            'context' => $context,
        ];
    }

    /**
     * Every record flattened into one searchable blob — the strongest way to prove
     * a secret never leaked into ANY field, however nested.
     */
    public function dump(): string
    {
        return print_r($this->records, true);
    }
}
