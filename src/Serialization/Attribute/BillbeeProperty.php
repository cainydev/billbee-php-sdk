<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization\Attribute;

use Attribute;

/**
 * Maps a model property onto an explicit Billbee wire name.
 *
 * Only needed where the wire name is not derivable by the default rule
 * (ucfirst of the property name), e.g. `sku` -> `SKU`, `ean` -> `EAN`,
 * `vatRateNormal` -> `Vat1Rate`, `attributes` -> `BasicAttributes`.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class BillbeeProperty
{
    public function __construct(
        public string $name,
    ) {
    }
}
