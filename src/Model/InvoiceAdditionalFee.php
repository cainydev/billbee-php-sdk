<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class InvoiceAdditionalFee
{
    public function __construct(
        public ?string $type = '',

        public float $gross = 0.0,

        public float $net = 0.0,

        public float $vatAmount = 0.0,

        public float $vatRate = 0.0,
    ) {
    }
}
