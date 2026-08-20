<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\OrdersEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Type\OrderState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The contract every collection-shaped endpoint inherits, exercised through
 * OrdersEndpoint as a representative.
 *
 * Laziness is the headline feature of the v4 surface, so these assertions count
 * transport requests rather than inspecting results.
 */
final class ResourceCollectionTest extends TestCase
{
    private FakeTransport $transport;

    private OrdersEndpoint $orders;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->orders = new OrdersEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function constructingAndFilteringIssuesNoRequest(): void
    {
        $endpoint = new OrdersEndpoint(new ApiClient($this->transport, SerializerFactory::default()));

        self::assertSame(0, $this->transport->requestCount());

        $filtered = $endpoint->where((new OrderQuery())->orderStates(OrderState::PAID));

        self::assertSame(0, $this->transport->requestCount(), 'where() must not issue a request.');

        $filtered->getIterator();

        self::assertSame(0, $this->transport->requestCount(), 'Obtaining the iterator must not fetch.');
    }

    #[Test]
    public function iterationFetchesTheFirstPageOnlyWhenItStarts(): void
    {
        $this->transport->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 1);

        $iterator = $this->orders->getIterator();
        self::assertSame(0, $this->transport->requestCount());

        $iterator->current();
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function foreachWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1], ['BillBeeOrderId' => 2]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 3]], page: 2, totalPages: 2);

        $ids = [];

        foreach ($this->orders as $order) {
            $ids[] = $order->id;
        }

        self::assertSame([1, 2, 3], $ids);
        self::assertSame(2, $this->transport->requestCount());
    }

    #[Test]
    public function breakingOutDoesNotFetchTheNextPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1], ['BillBeeOrderId' => 2]], page: 1, totalPages: 3)
            ->pushPage([['BillBeeOrderId' => 3]], page: 2, totalPages: 3)
            ->pushPage([['BillBeeOrderId' => 4]], page: 3, totalPages: 3);

        $seen = [];

        foreach ($this->orders as $order) {
            $seen[] = $order->id;
            break;
        }

        self::assertSame([1], $seen);
        self::assertSame(
            1,
            $this->transport->requestCount(),
            'break must abandon the walk without fetching page 2.',
        );
    }

    #[Test]
    public function breakingOnTheLastItemOfAPageDoesNotFetchTheNextOne(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1], ['BillBeeOrderId' => 2]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 3]], page: 2, totalPages: 2);

        $seen = [];

        foreach ($this->orders as $order) {
            $seen[] = $order->id;

            if ($order->id === 2) {
                break;
            }
        }

        self::assertSame([1, 2], $seen);
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function countCostsExactlyOneRequestAndReadsTotalRows(): void
    {
        $this->transport->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 40, totalRows: 4711, pageSize: 1);

        self::assertSame(4711, $this->orders->count());
        self::assertSame(1, $this->transport->requestCount(), 'count() must not traverse.');

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('orders', $request->path);
        self::assertSame(1, $request->query['page']);
        self::assertSame(1, $request->query['pageSize'], 'count() must ask for a single row.');
    }

    #[Test]
    public function countIsAlsoWhatCountableExposes(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 0, totalRows: 12, pageSize: 1);

        self::assertCount(12, $this->orders);
    }

    #[Test]
    public function countFallsBackToTheRowCountWhenThereIsNoPagingBlock(): void
    {
        $this->transport->pushEnvelope([['BillBeeOrderId' => 1], ['BillBeeOrderId' => 2]]);

        self::assertSame(2, $this->orders->count());
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function whereIsImmutable(): void
    {
        $query = (new OrderQuery())->pageSize(7)->shopIds(99);
        $filtered = $this->orders->where($query);

        self::assertNotSame($this->orders, $filtered, 'where() must return a new instance.');

        $this->transport->pushPage([], page: 1, totalPages: 1);
        $this->orders->page();
        $original = $this->transport->lastRequest()->query;

        $this->transport->pushPage([], page: 1, totalPages: 1);
        $filtered->page();
        $derived = $this->transport->lastRequest()->query;

        self::assertArrayNotHasKey('shopId', $original);
        self::assertSame(50, $original['pageSize']);

        self::assertSame([99], $derived['shopId']);
        self::assertSame(7, $derived['pageSize']);
    }

    #[Test]
    public function whereNullIsANoOp(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);
        $this->orders->page();
        $unfiltered = $this->transport->lastRequest()->query;

        $this->transport->pushPage([], page: 1, totalPages: 1);
        $this->orders->where(null)->page();

        self::assertSame($unfiltered, $this->transport->lastRequest()->query);
    }

    #[Test]
    public function whereNullClearsAPreviousFilter(): void
    {
        $filtered = $this->orders->where((new OrderQuery())->shopIds(5));

        $this->transport->pushPage([], page: 1, totalPages: 1);
        $filtered->where(null)->page();

        self::assertArrayNotHasKey('shopId', $this->transport->lastRequest()->query);
    }

    #[Test]
    public function pageReturnsTheEnvelopeWithItsPagingBlock(): void
    {
        $this->transport->pushPage([['BillBeeOrderId' => 1]], page: 2, totalPages: 9, totalRows: 90, pageSize: 10);

        $response = $this->orders->page();

        self::assertCount(1, $response);
        self::assertNotNull($response->paging);
        self::assertSame(2, $response->paging->page);
        self::assertSame(90, $response->paging->totalRows);
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function firstFetchesASinglePageOfSizeOne(): void
    {
        $this->transport->pushPage([['BillBeeOrderId' => 42]], page: 1, totalPages: 100, pageSize: 1);

        $order = $this->orders->first();

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(42, $order->id);
        self::assertSame(1, $this->transport->requestCount());
        self::assertSame(1, $this->transport->lastRequest()->query['pageSize']);
        self::assertSame(1, $this->transport->lastRequest()->query['page']);
    }

    #[Test]
    public function firstIsNullWhenNothingMatches(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 0);

        self::assertNull($this->orders->first());
    }

    #[Test]
    public function firstHonoursTheFilter(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 0);

        $this->orders->where((new OrderQuery())->shopIds(3))->first();

        self::assertSame([3], $this->transport->lastRequest()->query['shopId']);
    }

    #[Test]
    public function toArrayIsEagerAndWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 2]], page: 2, totalPages: 2);

        $orders = $this->orders->toArray();

        self::assertCount(2, $orders);
        self::assertSame(2, $this->transport->requestCount());
    }

    #[Test]
    public function iterationHonoursTheQueryPageSize(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        iterator_to_array($this->orders->where((new OrderQuery())->pageSize(17)), false);

        self::assertSame(17, $this->transport->lastRequest()->query['pageSize']);
    }

    #[Test]
    public function aCollectionCanBeIteratedMoreThanOnce(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 1)
            ->pushPage([['BillBeeOrderId' => 1]], page: 1, totalPages: 1);

        self::assertCount(1, iterator_to_array($this->orders, false));
        self::assertCount(1, iterator_to_array($this->orders, false));
        self::assertSame(2, $this->transport->requestCount());
    }
}
