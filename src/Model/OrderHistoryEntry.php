<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use DateTimeImmutable;

final class OrderHistoryEntry
{
    public function __construct(
        public ?DateTimeImmutable $created = null,

        public ?string $eventTypeName = null,

        public ?string $text = null,

        public ?string $employeeName = null,

        public ?int $typeId = null,
    ) {
    }
}
