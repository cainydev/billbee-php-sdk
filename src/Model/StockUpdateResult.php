<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class StockUpdateResult
{
    public function __construct(
        #[BillbeeProperty('SKU')]
        public ?string $sku = null,

        public ?float $oldStock = null,

        public ?float $currentStock = null,

        public ?float $unfulfilledAmount = null,

        public string $message = '',
    ) {
    }
}
