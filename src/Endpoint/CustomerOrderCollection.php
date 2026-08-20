<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Query\CustomerQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * The orders of one customer, as a lazy collection.
 *
 * Returned by {@see CustomersEndpoint::orders()}; never constructed directly.
 *
 * @extends ResourceCollection<Order>
 */
final class CustomerOrderCollection extends ResourceCollection
{
    public function __construct(
        ApiClient $client,
        private readonly int $customerId,
    ) {
        parent::__construct($client);
    }

    protected function path(): string
    {
        return "customers/{$this->customerId}/orders";
    }

    protected function model(): string
    {
        return Order::class;
    }

    protected function defaultQuery(): Query
    {
        return new CustomerQuery();
    }
}
