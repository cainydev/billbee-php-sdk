<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Model\CreateCustomerRequest;
use BillbeeDe\BillbeeAPI\Model\Customer;
use BillbeeDe\BillbeeAPI\Model\CustomerAddress;
use BillbeeDe\BillbeeAPI\Query\CustomerQuery;
use BillbeeDe\BillbeeAPI\Query\Query;
use InvalidArgumentException;

/**
 * @extends ResourceCollection<Customer>
 */
final class CustomersEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'customers';
    }

    protected function model(): string
    {
        return Customer::class;
    }

    protected function defaultQuery(): Query
    {
        return new CustomerQuery();
    }

    /**
     * @throws NotFoundException when no customer has this id.
     */
    public function find(int $id): Customer
    {
        self::assertValidId($id);

        return self::unwrap($this->client->get("customers/{$id}", Customer::class), 'customer', $id);
    }

    /**
     * {@see self::find()} without the try/catch: null instead of a 404.
     */
    public function findOrNull(int $id): ?Customer
    {
        try {
            return $this->find($id);
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * This customer's addresses, as a lazy collection. Issues no request until
     * iterated.
     */
    public function addresses(int $id): CustomerAddressCollection
    {
        self::assertValidId($id);

        return new CustomerAddressCollection($this->client, $id);
    }

    /**
     * This customer's orders, as a lazy collection. Issues no request until
     * iterated.
     */
    public function orders(int $id): CustomerOrderCollection
    {
        self::assertValidId($id);

        return new CustomerOrderCollection($this->client, $id);
    }

    /**
     * A single address, looked up by its own id rather than the customer's.
     *
     * @throws NotFoundException when no address has this id.
     */
    public function findAddress(int $addressId): CustomerAddress
    {
        self::assertValidId($addressId);

        return self::unwrap(
            $this->client->get("customers/addresses/{$addressId}", CustomerAddress::class),
            'customer address',
            $addressId,
        );
    }

    public function findAddressOrNull(int $addressId): ?CustomerAddress
    {
        try {
            return $this->findAddress($addressId);
        } catch (NotFoundException) {
            return null;
        }
    }

    public function create(CreateCustomerRequest $request): Customer
    {
        return self::unwrap($this->client->post('customers', Customer::class, $request), 'customer');
    }

    public function update(Customer $customer): Customer
    {
        if ($customer->id === null || $customer->id < 1) {
            throw new InvalidArgumentException('The customer must have a positive id to be updated.');
        }

        return self::unwrap(
            $this->client->put("customers/{$customer->id}", Customer::class, $customer),
            'customer',
            $customer->id,
        );
    }

    /**
     * @param array<string, mixed> $fields Field name => new value.
     */
    public function patchAddress(int $addressId, array $fields): CustomerAddress
    {
        return self::unwrap(
            $this->client->patch("customers/addresses/{$addressId}", CustomerAddress::class, $fields),
            'customer address',
            $addressId,
        );
    }

    private static function assertValidId(int $id): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException("Expected a positive id, got {$id}.");
        }
    }
}
