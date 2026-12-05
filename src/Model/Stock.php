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

    /**
     * Stock update that changes the product's quantity by $delta, relative to
     * the stockCurrent the Product was loaded with.
     *
     * Billbee applies NewQuantity as an absolute value, so this is
     * read-then-write: refetch the product first if its stock may have moved
     * since it was loaded.
     */
    public static function adjust(Product $product, float $delta, ?string $reason = null): Stock
    {
        $old = $product->stockCurrent ?? 0.0;

        return new Stock(
            sku: $product->sku,
            reason: $reason,
            oldQuantity: $old,
            newQuantity: $old + $delta,
            deltaQuantity: $delta,
        );
    }
}
