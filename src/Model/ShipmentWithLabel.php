<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use DateTimeImmutable;

final class ShipmentWithLabel
{
    public function __construct(
        public int $orderId,

        public ?int $providerId = null,

        public ?int $productId = null,

        public ?bool $changeStateToSend = null,

        public ?string $printerName = null,

        public ?int $weightInGram = null,

        public ?DateTimeImmutable $shipDate = null,

        public ?string $clientReference = null,

        public ?Dimensions $dimension = null,
    ) {
    }
}
