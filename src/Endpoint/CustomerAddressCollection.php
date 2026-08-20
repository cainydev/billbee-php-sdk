<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CustomerAddress;
use BillbeeDe\BillbeeAPI\Query\CustomerQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * The addresses of one customer, as a lazy collection.
 *
 * Returned by {@see CustomersEndpoint::addresses()}; never constructed directly.
 *
 * @extends ResourceCollection<CustomerAddress>
 */
final class CustomerAddressCollection extends ResourceCollection
{
    public function __construct(
        ApiClient $client,
        private readonly int $customerId,
    ) {
        parent::__construct($client);
    }

    protected function path(): string
    {
        return "customers/{$this->customerId}/addresses";
    }

    protected function model(): string
    {
        return CustomerAddress::class;
    }

    protected function defaultQuery(): Query
    {
        return new CustomerQuery();
    }
}
