<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeDateFormat;
use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use DateTimeImmutable;

/**
 * Represents a delivery note document in the Billbee API
 */
final class DeliveryNoteDocument
{
    public function __construct(
        public ?string $orderNumber = null,

        public ?string $deliveryNoteNumber = null,

        #[BillbeeProperty('PDFData')]
        public ?string $pdfData = null,

        #[BillbeeDateFormat('Y-m-d\TH:i:s')]
        public ?DateTimeImmutable $deliveryNoteDate = null,

        public ?string $pdfDownloadUrl = null,
    ) {
    }
}
