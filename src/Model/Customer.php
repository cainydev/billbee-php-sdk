<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

/**
 * Represents a customer in the Billbee API
 */
final class Customer
{
    public function __construct(
        public ?int $id = null,

        public ?string $name = null,

        public ?string $email = null,

        public ?string $tel1 = null,

        public ?string $tel2 = null,

        public ?int $number = null,

        public ?int $priceGroupId = null,

        public ?int $languageId = null,

        public ?string $vatId = null,

        public ?int $type = null,

        public ?CustomerMetaData $defaultMailAddress = null,

        public ?CustomerMetaData $defaultCommercialMailAddress = null,

        public ?CustomerMetaData $defaultStatusUpdatesMailAddress = null,

        public ?CustomerMetaData $defaultPhone1 = null,

        public ?CustomerMetaData $defaultPhone2 = null,

        public ?CustomerMetaData $defaultFax = null,

        /** @var CustomerMetaData[] */
        public array $metaData = [],
    ) {
    }
}
