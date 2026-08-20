<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeDateFormat;
use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\InvoiceType;
use BillbeeDe\BillbeeAPI\Type\PaymentType;
use BillbeeDe\BillbeeAPI\Type\VatMode;
use DateTimeImmutable;

final class Invoice
{
    public function __construct(
        #[BillbeeProperty('BillbeeId')]
        public int $id,

        public ?string $invoiceNumber = null,

        public ?InvoiceType $type = InvoiceType::INVOICE,

        public ?string $lastName = null,

        public ?string $firstName = null,

        public ?string $company = null,

        public ?int $customerNumber = null,

        public ?int $debtorNumber = null,

        #[BillbeeDateFormat('Y-m-d\TH:i:s.v', 'UTC')]
        public ?DateTimeImmutable $invoiceDate = null,

        public ?float $totalNet = 0.00,

        public ?float $totalGross = 0.00,

        public ?string $currency = 'EUR',

        public ?PaymentType $paymentTypeId = null,

        public ?string $orderNumber = null,

        public ?string $transactionId = null,

        public ?string $email = '',

        public ?string $shopName = null,

        /** @var InvoicePosition[] */
        public array $positions = [],
        #[BillbeeDateFormat('Y-m-d\TH:i:s.v', 'UTC')]
        public ?DateTimeImmutable $payDate = null,

        public VatMode $vatMode = VatMode::DEFAULT,

        public ?VatFlags $vatFlags = null,

        public ?string $shippingCountry = null,

        public ?string $title = null,

        public ?string $salutation = null,

        /** @var InvoiceAdditionalFee[] */
        public array $additionalFees = [],
        public ?string $merchantVatId = null,

        public ?string $customerVatId = null,
    ) {
    }
}
