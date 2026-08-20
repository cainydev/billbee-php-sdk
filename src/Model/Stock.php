<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class Stock
{
    public function __construct(
        public ?string $sku,

        public ?int $stockId = null,

        public ?string $reason = null,

        public ?float $oldQuantity = 0,

        public ?float $newQuantity = 0,

        public float $deltaQuantity = 0,

        public bool $autosubtractReservedAmount = false,
    ) {
    }

    public static function fromProduct(Product $product): Stock
    {
        return new Stock(
            sku: $product->sku,
            oldQuantity: $product->stockCurrent,
        );
    }
}
