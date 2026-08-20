<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model\Search;

final readonly class OrderResult
{
    public function __construct(
        public int $id,

        public string $externalReference = '',

        public string $buyerName = '',

        public string $invoiceNumber = '',

        public string $customerName = '',

        public string $articleTexts = '',
    ) {
    }
}
