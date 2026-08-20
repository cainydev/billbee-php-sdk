<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class OrderItem
{
    public function __construct(
        public ?int $billbeeId = null,

        public ?string $transactionId = null,

        public ?SoldProduct $product = null,

        public ?float $quantity = null,

        public ?float $totalPrice = null,

        public ?float $unrebatedTotalPrice = null,

        public ?float $taxAmount = null,

        public ?int $taxIndex = null,

        public ?float $discount = null,

        /** @var OrderItemAttribute[] $attributes */
        public ?array $attributes = [],

        public ?bool $getPriceFromArticleIfAny = null,

        public ?bool $isCoupon = null,

        public ?bool $dontAdjustStock = null,

        public ?string $serialNumber = null,

        #[BillbeeProperty('InvoiceSKU')]
        public ?string $invoiceSku = null,
    ) {
    }
}
