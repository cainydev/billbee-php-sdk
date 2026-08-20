<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class ShipmentWithLabelResult
{
    public function __construct(
        public int $orderId,

        public ?string $orderReference = null,

        public ?string $shippingId = null,

        public ?string $trackingUrl = null,

        public ?string $labelDataPdf = null,

        public ?string $exportDocsPdf = null,

        public ?string $carrier = null,

        public ?string $shippingDate = null,
    ) {
    }
}
