<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\EventsEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Event;
use BillbeeDe\BillbeeAPI\Query\EventQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Type\EventType;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EventsEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private EventsEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new EventsEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function pageWithDefaults(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->page();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('events', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
    }

    #[Test]
    public function whereAppliesEveryFilter(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->where(
            (new EventQuery())
                ->page(2)
                ->pageSize(25)
                ->minDate(new DateTimeImmutable('2020-01-01T00:00:00+00:00'))
                ->maxDate(new DateTimeImmutable('2020-12-31T00:00:00+00:00'))
                ->typeIds(1, 2, 2)
                ->orderId(99),
        )->page();

        self::assertSame([
            'page' => 2,
            'pageSize' => 25,
            'minDate' => '2020-01-01T00:00:00+00:00',
            'maxDate' => '2020-12-31T00:00:00+00:00',
            'typeId' => [1, 2],
            'orderId' => 99,
        ], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function typesAcceptsTheEnum(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint
            ->where((new EventQuery())->types(EventType::ORDER_IMPORTED, EventType::BILL_PRINTED))
            ->page();

        self::assertSame([0, 1], $this->transport->lastRequest()->query['typeId']);
    }

    #[Test]
    public function iteratingWalksEveryPage(): void
    {
        $this->transport
            ->pushPage(
                [['Id' => 1, 'Created' => '2020-01-01T00:00:00.000', 'TypeId' => 0]],
                page: 1,
                totalPages: 2,
            )
            ->pushPage(
                [['Id' => 2, 'Created' => '2020-01-02T00:00:00.000', 'TypeId' => 0]],
                page: 2,
                totalPages: 2,
            );

        $events = iterator_to_array($this->endpoint, false);

        self::assertCount(2, $events);
    }
}
