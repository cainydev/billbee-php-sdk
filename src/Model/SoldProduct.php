<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class SoldProduct
{
    public function __construct(
        public ?string $id,

        public ?string $oldId = null,

        public ?int $billbeeId = null,

        public ?string $title = null,

        public ?int $weight = null,

        #[BillbeeProperty('SKU')]
        public ?string $sku = null,

        public ?string $skuOrId = null,

        public ?bool $isDigital = null,

        #[BillbeeProperty('EAN')]
        public ?string $ean = null,

        #[BillbeeProperty('TARICCode')]
        public ?string $taric = null,

        public ?string $countryOfOrigin = null,
    ) {
    }
}
