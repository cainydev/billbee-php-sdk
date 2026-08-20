<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class StockCode
{
    public function __construct(
        public string $sku,

        public int $stockId,

        public string $stockCode,
    ) {
    }
}
