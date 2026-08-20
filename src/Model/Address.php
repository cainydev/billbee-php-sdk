<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeIgnore;
use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

/**
 * Represents an address in the Billbee API
 */
final class Address
{
    public function __construct(
        #[BillbeeProperty('BillbeeId')]
        public int $id,

        public ?string $city = null,

        public ?string $street = null,

        public ?string $company = null,

        public ?string $line2 = null,

        public ?string $line3 = null,

        public ?string $zip = null,

        public ?string $state = null,

        public ?string $country = null,

        public ?string $countryISO2 = null,

        public ?string $firstName = null,

        public ?string $lastName = null,

        public ?string $phone = null,

        public ?string $email = null,

        public ?string $houseNumber = null,

        public ?string $nameAddition = null,

        /** Not mapped by the API, for local use */
        #[BillbeeIgnore]
        public mixed $comment = null,
    ) {
    }
}
