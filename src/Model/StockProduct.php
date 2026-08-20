<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class StockProduct
{
    public function __construct(
        public ?string $name,

        public int $stockId,

        public ?float $stockCurrent,

        public ?float $stockWarning,

        public ?string $stockCode,

        public ?float $unfulfilledAmount,

        public ?float $stockDesired,
    ) {
    }
}
