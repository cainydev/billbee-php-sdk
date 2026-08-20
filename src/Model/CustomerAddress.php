<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\AddressType;

/**
 * Represents a customer address in the Billbee API
 */
final class CustomerAddress
{
    public function __construct(
        public ?int $id = null,

        public AddressType $addressType = AddressType::INVOICE,

        public ?int $customerId = null,

        public ?string $company = null,

        public ?string $firstName = null,

        public ?string $lastName = null,

        public ?string $name2 = null,

        public ?string $street = null,

        #[BillbeeProperty('Housenumber')]
        public ?string $houseNumber = null,

        public ?string $zip = null,

        public ?string $city = null,

        public ?string $state = null,

        public ?string $countryCode = null,

        public ?string $email = null,

        #[BillbeeProperty('Tel1')]
        public ?string $phone1 = null,

        #[BillbeeProperty('Tel2')]
        public ?string $phone2 = null,

        public ?string $fax = null,

        #[BillbeeProperty('FullAddr')]
        public ?string $fullAddress = null,

        public ?string $addressAddition = null,
    ) {
    }
}
