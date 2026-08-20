<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

/**
 * Represents a cloud storage in the Billbee API
 */
final class CloudStorage
{
    public function __construct(
        public int $id,

        public ?string $name = null,

        public ?string $type = null,

        public bool $usedAsPrinter = false,
    ) {
    }
}
