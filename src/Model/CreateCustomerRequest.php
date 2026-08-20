<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

/**
 * Represents a create customer request in the Billbee API
 */
final class CreateCustomerRequest
{
    public function __construct(
        public CustomerAddress $address,
    ) {
    }
}
