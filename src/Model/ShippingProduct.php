<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class ShippingProduct
{
    public function __construct(
        #[BillbeeProperty('id')]
        public int $id,

        #[BillbeeProperty('displayName')]
        public ?string $displayName = null,

        #[BillbeeProperty('productName')]
        public ?string $productName = null,
    ) {
    }
}
