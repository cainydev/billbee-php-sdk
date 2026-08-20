<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\ShipmentType;

final class Shipment
{
    public function __construct(
        public ?string $shippingId = null,

        public ?string $orderId = null,

        public ?string $comment = null,

        public ?int $shippingProviderId = null,

        #[BillbeeProperty('ShippingProviderProductId')]
        public ?int $shippingProductId = null,

        public ?int $carrierId = null,

        #[BillbeeProperty('ShipmentType')]
        public ?ShipmentType $type = ShipmentType::SHIPMENT,
    ) {
    }
}
