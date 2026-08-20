<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model\Search;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final readonly class ProductResult
{
    public function __construct(
        public int $id,

        public string $shortText = '',

        #[BillbeeProperty('SKU')]
        public string $sku = '',

        public string $tags = '',
    ) {
    }
}
