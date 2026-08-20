<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\InvoiceEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Query\InvoiceQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InvoiceEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private InvoiceEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new InvoiceEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function getInvoicesWithDefaults(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->getInvoices();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('orders/invoices', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
    }

    #[Test]
    public function getInvoicesWithEveryFilter(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->getInvoices(
            (new InvoiceQuery())
                ->page(2)
                ->pageSize(30)
                ->minInvoiceDate(new DateTimeImmutable('2020-01-01T00:00:00+00:00'))
                ->maxInvoiceDate(new DateTimeImmutable('2020-12-31T00:00:00+00:00'))
                ->shopIds(1, 1, 2)
                ->orderStateIds(3, 3)
                ->tags('a', 'a', 'b')
                ->minPayDate(new DateTimeImmutable('2020-02-01T00:00:00+00:00'))
                ->maxPayDate(new DateTimeImmutable('2020-03-01T00:00:00+00:00'))
                ->includePositions(),
        );

        self::assertSame([
            'page' => 2,
            'pageSize' => 30,
            'minInvoiceDate' => '2020-01-01T00:00:00+00:00',
            'maxInvoiceDate' => '2020-12-31T00:00:00+00:00',
            'shopId' => [1, 2],
            'orderStateId' => [3],
            'tag' => ['a', 'b'],
            'minPayDate' => '2020-02-01T00:00:00+00:00',
            'maxPayDate' => '2020-03-01T00:00:00+00:00',
            'includePositions' => 'true',
        ], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function allInvoicesWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillbeeId' => 1]], page: 1, totalPages: 2)
            ->pushPage([['BillbeeId' => 2]], page: 2, totalPages: 2);

        $invoices = iterator_to_array($this->endpoint->allInvoices(), false);

        self::assertCount(2, $invoices);
        self::assertNotEmpty($invoices);
    }
}
