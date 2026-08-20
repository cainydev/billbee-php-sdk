<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class InvoicePosition
{
    public function __construct(
        #[BillbeeProperty('BillbeeId')]
        public int $id,

        public int $position,

        public float $amount = 0.00,

        public float $netValue = 0.00,

        public float $totalNetValue = 0.00,

        public float $grossValue = 0.00,

        public float $totalGrossValue = 0.00,

        public ?float $vatRate = 0.00,

        #[BillbeeProperty('ArticleBillbeeId')]
        public ?int $articleId = null,

        public ?string $sku = '',

        public ?string $title = '',

        public float $totalVatAmount = 0,

        public ?float $rebatePercent = null,
    ) {
    }
}
