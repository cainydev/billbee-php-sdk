<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CreateCustomerRequest;
use BillbeeDe\BillbeeAPI\Model\Customer;
use BillbeeDe\BillbeeAPI\Model\CustomerAddress;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Query\CustomerQuery;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use Generator;
use InvalidArgumentException;

final readonly class CustomersEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<Customer>
     */
    public function getCustomers(?CustomerQuery $query = null): BillbeeResponse
    {
        return $this->client->getList('customers', Customer::class, ($query ?? new CustomerQuery())->toArray());
    }

    /**
     * @return Generator<int, Customer>
     */
    public function allCustomers(?CustomerQuery $query = null): Generator
    {
        $query ??= new CustomerQuery();

        return $this->client->paginate('customers', Customer::class, $query->toArray(), $query->getPageSize());
    }

    /**
     * @return BillbeeResponse<Customer>
     */
    public function getCustomer(int $id): BillbeeResponse
    {
        self::assertValidId($id);

        return $this->client->get("customers/{$id}", Customer::class);
    }

    /**
     * @return BillbeeResponse<CustomerAddress>
     */
    public function getCustomerAddresses(int $id, ?CustomerQuery $query = null): BillbeeResponse
    {
        self::assertValidId($id);

        return $this->client->getList(
            "customers/{$id}/addresses",
            CustomerAddress::class,
            ($query ?? new CustomerQuery())->toArray(),
        );
    }

    /**
     * @return Generator<int, CustomerAddress>
     */
    public function allCustomerAddresses(int $id, ?CustomerQuery $query = null): Generator
    {
        self::assertValidId($id);
        $query ??= new CustomerQuery();

        return $this->client->paginate(
            "customers/{$id}/addresses",
            CustomerAddress::class,
            $query->toArray(),
            $query->getPageSize(),
        );
    }

    /**
     * @return BillbeeResponse<CustomerAddress>
     */
    public function getCustomerAddress(int $id): BillbeeResponse
    {
        self::assertValidId($id);

        return $this->client->get("customers/addresses/{$id}", CustomerAddress::class);
    }

    /**
     * @return BillbeeResponse<Order>
     */
    public function getCustomerOrders(int $id, ?CustomerQuery $query = null): BillbeeResponse
    {
        self::assertValidId($id);

        return $this->client->getList(
            "customers/{$id}/orders",
            Order::class,
            ($query ?? new CustomerQuery())->toArray(),
        );
    }

    /**
     * @return Generator<int, Order>
     */
    public function allCustomerOrders(int $id, ?CustomerQuery $query = null): Generator
    {
        self::assertValidId($id);
        $query ??= new CustomerQuery();

        return $this->client->paginate(
            "customers/{$id}/orders",
            Order::class,
            $query->toArray(),
            $query->getPageSize(),
        );
    }

    /**
     * @return BillbeeResponse<Customer>
     */
    public function createCustomer(CreateCustomerRequest $request): BillbeeResponse
    {
        return $this->client->post('customers', Customer::class, $request);
    }

    /**
     * @return BillbeeResponse<Customer>
     */
    public function updateCustomer(Customer $customer): BillbeeResponse
    {
        if ($customer->id === null || $customer->id < 1) {
            throw new InvalidArgumentException('The customer must have a positive id to be updated.');
        }

        return $this->client->put("customers/{$customer->id}", Customer::class, $customer);
    }

    /**
     * @param array<string, mixed> $fields
     * @return BillbeeResponse<CustomerAddress>
     */
    public function patchAddress(int $addressId, array $fields): BillbeeResponse
    {
        return $this->client->patch("customers/addresses/{$addressId}", CustomerAddress::class, $fields);
    }

    private static function assertValidId(int $id): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException("Expected a positive id, got {$id}.");
        }
    }
}
