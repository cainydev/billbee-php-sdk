<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeDateFormat;
use DateTimeImmutable;

/**
 * Represents a comment in the Billbee API
 */
final class Comment
{
    public function __construct(
        public int $id,

        #[BillbeeDateFormat('Y-m-d\TH:i:s.v\Z', 'UTC')]
        public ?DateTimeImmutable $created = null,

        public bool $fromCustomer = false,

        public ?string $text = null,

        public ?string $name = null,
    ) {
    }
}
