<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeDateFormat;
use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use DateTimeImmutable;

final class InvoiceDocument
{
    public function __construct(
        public ?string $orderNumber,

        public ?string $invoiceNumber = null,

        #[BillbeeProperty('PDFData')]
        public ?string $pdfData = null,

        #[BillbeeDateFormat('Y-m-d\TH:i:s.v')]
        public ?DateTimeImmutable $invoiceDate = null,

        public float $totalGross = 0.00,

        public float $totalNet = 0.00,

        public ?string $pdfDownloadUrl = null,
    ) {
    }
}
