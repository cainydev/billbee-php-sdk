<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\CustomersEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CreateCustomerRequest;
use BillbeeDe\BillbeeAPI\Model\Customer;
use BillbeeDe\BillbeeAPI\Model\CustomerAddress;
use BillbeeDe\BillbeeAPI\Query\CustomerQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CustomersEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private CustomersEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new CustomersEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function getCustomers(): void
    {
        $this->transport->pushPage([['Id' => 1]], page: 1, totalPages: 1);

        $response = $this->endpoint->getCustomers();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('customers', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function allCustomersWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1]], page: 1, totalPages: 2)
            ->pushPage([['Id' => 2]], page: 2, totalPages: 2);

        self::assertCount(2, iterator_to_array($this->endpoint->allCustomers(), false));
    }

    #[Test]
    public function getCustomer(): void
    {
        $this->transport->pushEnvelope(['Id' => 42]);

        $response = $this->endpoint->getCustomer(42);

        self::assertSame('customers/42', $this->transport->lastRequest()->path);
        self::assertInstanceOf(Customer::class, $response->data);
    }

    #[Test]
    public function getCustomerAddresses(): void
    {
        $this->transport->pushPage([['Id' => 1]], page: 1, totalPages: 1);

        $response = $this->endpoint->getCustomerAddresses(42, (new CustomerQuery())->page(2)->pageSize(10));

        $request = $this->transport->lastRequest();
        self::assertSame('customers/42/addresses', $request->path);
        self::assertSame(['page' => 2, 'pageSize' => 10], $request->query);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function getCustomerAddress(): void
    {
        $this->transport->pushEnvelope(['Id' => 9]);

        $this->endpoint->getCustomerAddress(9);

        self::assertSame('customers/addresses/9', $this->transport->lastRequest()->path);
    }

    #[Test]
    public function getCustomerOrders(): void
    {
        $this->transport->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 1);

        $response = $this->endpoint->getCustomerOrders(42);

        self::assertSame('customers/42/orders', $this->transport->lastRequest()->path);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function allCustomerOrdersWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 2]], page: 2, totalPages: 2);

        self::assertCount(2, iterator_to_array($this->endpoint->allCustomerOrders(42), false));
    }

    #[Test]
    public function createCustomer(): void
    {
        $this->transport->pushEnvelope(['Id' => 1]);

        $this->endpoint->createCustomer(new CreateCustomerRequest(new CustomerAddress()));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('customers', $request->path);
    }

    #[Test]
    public function updateCustomer(): void
    {
        $this->transport->pushEnvelope(['Id' => 7]);

        $this->endpoint->updateCustomer(new Customer(id: 7));

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('customers/7', $request->path);
    }

    #[Test]
    public function updateCustomerRejectsAMissingId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->updateCustomer(new Customer());
    }

    #[Test]
    public function patchAddress(): void
    {
        $this->transport->pushEnvelope(['Id' => 3]);

        $this->endpoint->patchAddress(3, ['Street' => 'Main']);

        $request = $this->transport->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('customers/addresses/3', $request->path);
        self::assertSame(['Street' => 'Main'], json_decode((string) $request->body, true));
    }

    /**
     * @return array<string, array{callable(CustomersEndpoint): mixed}>
     */
    public static function invalidIdCalls(): array
    {
        return [
            'getCustomer' => [static fn (CustomersEndpoint $e): mixed => $e->getCustomer(0)],
            'getCustomerAddresses' => [static fn (CustomersEndpoint $e): mixed => $e->getCustomerAddresses(0)],
            'getCustomerAddress' => [static fn (CustomersEndpoint $e): mixed => $e->getCustomerAddress(-1)],
            'getCustomerOrders' => [static fn (CustomersEndpoint $e): mixed => $e->getCustomerOrders(0)],
        ];
    }

    /**
     * @param callable(CustomersEndpoint): mixed $call
     */
    #[Test]
    #[DataProvider('invalidIdCalls')]
    public function itRejectsNonPositiveIds(callable $call): void
    {
        $this->expectException(InvalidArgumentException::class);

        $call($this->endpoint);
    }
}
