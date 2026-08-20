<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

/**
 * Represents a bill of material product in the Billbee API
 */
final class BillOfMaterialProduct
{
    public function __construct(
        public int $articleId,

        public float $amount,

        #[BillbeeProperty('SKU')]
        public ?string $sku = null,
    ) {
    }
}
