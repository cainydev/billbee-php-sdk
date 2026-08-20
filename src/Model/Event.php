<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeDateFormat;
use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\EventType;
use DateTimeImmutable;

final class Event
{
    public function __construct(
        public int $id,

        #[BillbeeDateFormat('Y-m-d\TH:i:s.v')]
        public DateTimeImmutable $created,

        #[BillbeeProperty('TypeId')]
        public EventType $type = EventType::ACCOUNT_CREATED,

        public ?string $typeText = '',

        public ?string $employeeId = null,

        public ?string $employeeName = '',

        public ?int $orderId = null,
    ) {
    }
}
