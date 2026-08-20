<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\CustomersEndpoint;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CreateCustomerRequest;
use BillbeeDe\BillbeeAPI\Model\Customer;
use BillbeeDe\BillbeeAPI\Model\CustomerAddress;
use BillbeeDe\BillbeeAPI\Model\Order;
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
    public function page(): void
    {
        $this->transport->pushPage([['Id' => 1]], page: 1, totalPages: 1);

        $response = $this->endpoint->page();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('customers', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function iteratingWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1]], page: 1, totalPages: 2)
            ->pushPage([['Id' => 2]], page: 2, totalPages: 2);

        self::assertCount(2, iterator_to_array($this->endpoint, false));
    }

    #[Test]
    public function find(): void
    {
        $this->transport->pushEnvelope(['Id' => 42]);

        $customer = $this->endpoint->find(42);

        self::assertSame('customers/42', $this->transport->lastRequest()->path);
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame(42, $customer->id);
    }

    #[Test]
    public function findOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findOrNull(42));
    }

    #[Test]
    public function addressesIsALazyCollection(): void
    {
        $collection = $this->endpoint->addresses(42);

        self::assertSame(0, $this->transport->requestCount());

        $this->transport->pushPage([['Id' => 1]], page: 1, totalPages: 1);

        $response = $collection->where((new CustomerQuery())->page(2)->pageSize(10))->page();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('customers/42/addresses', $request->path);
        self::assertSame(['page' => 2, 'pageSize' => 10], $request->query);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function addressesWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1]], page: 1, totalPages: 2)
            ->pushPage([['Id' => 2]], page: 2, totalPages: 2);

        $addresses = iterator_to_array($this->endpoint->addresses(42), false);

        self::assertCount(2, $addresses);
    }

    #[Test]
    public function findAddress(): void
    {
        $this->transport->pushEnvelope(['Id' => 9]);

        $address = $this->endpoint->findAddress(9);

        self::assertSame('customers/addresses/9', $this->transport->lastRequest()->path);
        self::assertSame(9, $address->id);
    }

    #[Test]
    public function findAddressOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findAddressOrNull(9));
    }

    #[Test]
    public function ordersIsALazyCollection(): void
    {
        $collection = $this->endpoint->orders(42);

        self::assertSame(0, $this->transport->requestCount());

        $this->transport->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 1);

        $response = $collection->page();

        self::assertSame('customers/42/orders', $this->transport->lastRequest()->path);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function ordersWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 2]], page: 2, totalPages: 2);

        $orders = iterator_to_array($this->endpoint->orders(42), false);

        self::assertCount(2, $orders);
    }

    #[Test]
    public function createReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['Id' => 1]);

        $customer = $this->endpoint->create(new CreateCustomerRequest(new CustomerAddress()));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('customers', $request->path);
        self::assertSame(1, $customer->id);
    }

    #[Test]
    public function updateReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['Id' => 7]);

        $customer = $this->endpoint->update(new Customer(id: 7));

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('customers/7', $request->path);
        self::assertSame(7, $customer->id);
    }

    #[Test]
    public function updateRejectsAMissingId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->update(new Customer());
    }

    #[Test]
    public function patchAddressReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['Id' => 3]);

        $address = $this->endpoint->patchAddress(3, ['Street' => 'Main']);

        $request = $this->transport->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('customers/addresses/3', $request->path);
        self::assertSame(['Street' => 'Main'], json_decode((string) $request->body, true));
        self::assertSame(3, $address->id);
    }

    /**
     * @return array<string, array{callable(CustomersEndpoint): mixed}>
     */
    public static function invalidIdCalls(): array
    {
        return [
            'find' => [static fn (CustomersEndpoint $e): mixed => $e->find(0)],
            'addresses' => [static fn (CustomersEndpoint $e): mixed => $e->addresses(0)],
            'findAddress' => [static fn (CustomersEndpoint $e): mixed => $e->findAddress(-1)],
            'orders' => [static fn (CustomersEndpoint $e): mixed => $e->orders(0)],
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
