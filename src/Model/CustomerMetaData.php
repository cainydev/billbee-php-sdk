<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\CustomerMetaDataType;

/**
 * Represents customer metadata in the Billbee API
 */
final class CustomerMetaData
{
    public function __construct(
        public int $id = 0,

        #[BillbeeProperty('TypeId')]
        public CustomerMetaDataType $type = CustomerMetaDataType::MAIL,

        public ?string $typeName = '',

        public ?string $subType = '',

        public ?string $value = '',
    ) {
    }
}
