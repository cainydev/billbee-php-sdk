<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\PaymentType;
use DateTimeImmutable;

final class Payment
{
    public function __construct(
        #[BillbeeProperty('BillbeeId')]
        public int $id,

        public ?string $transactionId = null,

        public ?DateTimeImmutable $payDate = null,

        #[BillbeeProperty('PaymentType')]
        public ?PaymentType $paymentMethod = null,

        public ?string $sourceTechnology = null,

        public ?string $sourceText = null,

        public ?float $payValue = null,

        public ?string $purpose = null,

        public ?string $name = null,
    ) {
    }
}
