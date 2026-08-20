<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\OrderState;
use BillbeeDe\BillbeeAPI\Type\PaymentType;
use BillbeeDe\BillbeeAPI\Type\VatMode;
use DateTimeImmutable;

final class Order
{
    public function __construct(
        #[BillbeeProperty('BillBeeOrderId')]
        public ?int $id = null,

        #[BillbeeProperty('BillBeeParentOrderId')]
        public ?int $parentOrderId = null,

        #[BillbeeProperty('Id')]
        public ?string $externalId = null,

        public ?bool $acceptLossOfReturnRight = null,

        public ?string $orderNumber = null,

        public OrderState $state = OrderState::ORDERED,

        public ?VatMode $vatMode = VatMode::DEFAULT,

        public ?DateTimeImmutable $createdAt = null,

        public ?DateTimeImmutable $shippedAt = null,

        public ?DateTimeImmutable $confirmedAt = null,

        public ?DateTimeImmutable $payedAt = null,

        public ?string $sellerComment = null,

        /** @var Comment[] $comments */
        public ?array $comments = null,

        public ?string $invoiceNumberPrefix = null,

        public ?string $invoiceNumberPostfix = null,

        public ?int $invoiceNumber = null,

        public ?DateTimeImmutable $invoiceDate = null,

        public ?Address $invoiceAddress = null,

        public ?Address $shippingAddress = null,

        public ?PaymentType $paymentMethod = null,

        public ?float $shippingCost = null,

        public ?float $totalCost = null,

        public ?float $adjustmentCost = null,

        public ?string $adjustmentReason = null,

        /** @var OrderItem[] */
        public array $orderItems = [],

        public ?string $currency = null,

        public ?OrderUser $seller = null,

        public ?OrderUser $buyer = null,

        public ?DateTimeImmutable $updatedAt = null,

        public ?float $taxRate1 = null,

        public ?float $taxRate2 = null,

        public ?string $vatId = null,

        /** @var string[]|null */
        public ?array $tags = [],

        public ?float $shipWeightKg = null,

        public ?string $languageCode = null,

        public ?float $paidAmount = null,

        public ?int $shippingProfileId = null,

        public ?string $shippingProfileName = null,

        public ?int $shippingProviderId = null,

        public ?int $shippingProviderProductId = null,

        public ?string $shippingProviderName = null,

        public ?string $shippingProviderProductName = null,

        public ?string $paymentInstruction = null,

        #[BillbeeProperty('IsCancelationFor')]
        public ?string $isCancellationFor = null,

        public ?string $paymentTransactionId = null,

        public ?string $deliverySourceCountryCode = null,

        public ?string $customInvoiceNote = null,

        public ?string $customerNumber = null,

        public ?string $distributionCenter = null,

        public ?Customer $customer = null,

        /** @var Payment[]|null */
        public ?array $payments = [],

        public ?float $rebateDifference = null,

        /** @var Shipment[]|null */
        #[BillbeeProperty('ShippingIds')]
        public ?array $shipments = [],

        /** @var array<OrderHistoryEntry> */
        #[BillbeeProperty('History')]
        public ?array $historyEntries = [],

        public ?DateTimeImmutable $lastModifiedAt = null,

        public ?int $apiAccountId = null,

        public ?string $apiAccountName = null,

        public ?string $merchantVatId = null,

        public ?string $customerVatId = null,

        public ?string $paymentReference = null,
    ) {
    }
}
