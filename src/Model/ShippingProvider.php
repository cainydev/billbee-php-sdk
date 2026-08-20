<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class ShippingProvider
{
    public function __construct(
        #[BillbeeProperty('id')]
        public int $id,

        #[BillbeeProperty('name')]
        public ?string $name = null,

        /** @var ShippingProduct[] $products */
        #[BillbeeProperty('products')]
        public array $products = [],
    ) {
    }
}
