<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Category;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApiClientTest extends TestCase
{
    private FakeTransport $transport;

    private ApiClient $client;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->client = new ApiClient($this->transport, SerializerFactory::default());
    }

    #[Test]
    public function itUnwrapsASingleObjectEnvelope(): void
    {
        $this->transport->pushEnvelope(['Id' => 7, 'Name' => 'Books']);

        $response = $this->client->get('products/category', Category::class);

        self::assertInstanceOf(Category::class, $response->data);
        self::assertSame(7, $response->data->id);
        self::assertSame('Books', $response->data->name);
        self::assertNull($response->paging);
    }

    #[Test]
    public function itUnwrapsAListEnvelopeWithPaging(): void
    {
        $this->transport->pushPage([['Id' => 1, 'Name' => 'A'], ['Id' => 2, 'Name' => 'B']], page: 1, totalPages: 3, totalRows: 5);

        $response = $this->client->getList('products/category', Category::class);

        self::assertCount(2, $response);
        self::assertSame([1, 2], array_map(static fn (Category $c): ?int => $c->id, $response->all()));
        self::assertNotNull($response->paging);
        self::assertSame(1, $response->paging->page);
        self::assertSame(3, $response->paging->totalPages);
        self::assertSame(5, $response->paging->totalRows);
        self::assertTrue($response->paging->hasMorePages());
        self::assertSame(2, $response->paging->nextPage());
    }

    #[Test]
    public function itThrowsApiExceptionOnNonZeroErrorCode(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 4, errorMessage: 'Order not found');

        try {
            $this->client->get('orders/1', Order::class);
            self::fail('Expected an ApiException.');
        } catch (ApiException $e) {
            self::assertSame(4, $e->errorCode);
            self::assertSame('Order not found', $e->errorMessage);
            self::assertSame('Order not found', $e->getMessage());
            self::assertSame(200, $e->statusCode);
        }
    }

    #[Test]
    public function itThrowsApiExceptionEvenWithoutAnErrorMessage(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 99);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('error code 99');

        $this->client->get('orders/1', Order::class);
    }

    #[Test]
    public function itTreatsErrorCodeZeroAsSuccess(): void
    {
        $this->transport->pushEnvelope(['Id' => 1, 'Name' => 'Fine'], errorCode: 0);

        $response = $this->client->get('products/category', Category::class);

        self::assertInstanceOf(Category::class, $response->data);
    }

    #[Test]
    public function itWrapsABareJsonArrayAsAListPayload(): void
    {
        // shipment/shippingproviders and webhooks answer without an envelope.
        $this->transport->push('[{"Id":1,"Name":"A"},{"Id":2,"Name":"B"}]');

        $response = $this->client->getList('webhooks', Category::class);

        self::assertCount(2, $response);
        self::assertNull($response->paging);
    }

    #[Test]
    public function itWrapsABareJsonObjectAsASinglePayload(): void
    {
        $this->transport->push('{"Id":5,"Name":"Solo"}');

        $response = $this->client->get('webhooks/abc', Category::class);

        self::assertInstanceOf(Category::class, $response->data);
        self::assertSame(5, $response->data->id);
    }

    #[Test]
    public function aNullTypeDiscardsTheBody(): void
    {
        $this->transport->push('this is not even json');

        $response = $this->client->post('orders/1/tags', null, ['Tags' => ['x']]);

        self::assertNull($response->data);
        self::assertTrue($response->isEmpty());
    }

    #[Test]
    public function aNullTypeStillRaisesOnAnEnvelopeError(): void
    {
        // Discarding the payload must not mean discarding the error: every
        // fire-and-forget write depends on this.
        $this->transport->pushEnvelope(null, errorCode: 12, errorMessage: 'rejected');

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('rejected');

        $this->client->put('orders/1/orderstate', null, ['NewStateId' => 2]);
    }

    #[Test]
    public function aNullTypeToleratesAnEmptyBody(): void
    {
        $this->transport->push('');

        $response = $this->client->delete('webhooks');

        self::assertNull($response->data);
    }

    #[Test]
    public function anEmptyBodyForATypedCallIsASerializationError(): void
    {
        $this->transport->push('');

        $this->expectException(SerializationException::class);

        $this->client->get('orders/1', Order::class);
    }

    #[Test]
    public function aMissingDataFieldYieldsAnEmptyList(): void
    {
        $this->transport->push('{"ErrorCode":0,"Paging":{"Page":1,"TotalPages":1}}');

        $response = $this->client->getList('orders', Order::class);

        self::assertTrue($response->isEmpty());
        self::assertSame([], $response->all());
    }

    #[Test]
    public function itSerializesTheRequestBody(): void
    {
        $this->transport->pushEnvelope(null);

        $this->client->post('orders/1/tags', null, ['Tags' => ['a', 'b']]);

        $body = $this->transport->lastRequest()->body;
        self::assertNotNull($body);
        self::assertSame(['Tags' => ['a', 'b']], json_decode($body, true));
    }

    #[Test]
    public function itPassesAPreEncodedStringBodyThrough(): void
    {
        $this->transport->pushEnvelope(null);

        $this->client->post('orders/1/tags', null, '{"raw":true}');

        self::assertSame('{"raw":true}', $this->transport->lastRequest()->body);
    }

    // --- pagination ------------------------------------------------------

    #[Test]
    public function paginateWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 3)
            ->pushPage([['Id' => 2, 'Name' => 'B']], page: 2, totalPages: 3)
            ->pushPage([['Id' => 3, 'Name' => 'C']], page: 3, totalPages: 3);

        $ids = [];

        foreach ($this->client->paginate('products/category', Category::class) as $category) {
            $ids[] = $category->id;
        }

        self::assertSame([1, 2, 3], $ids);
        self::assertSame(3, $this->transport->requestCount());

        // Each request must ask for the next page in turn.
        self::assertSame([1, 2, 3], array_map(
            static fn ($r): mixed => $r->query['page'],
            $this->transport->requests(),
        ));
    }

    #[Test]
    public function paginateStopsAfterASinglePage(): void
    {
        $this->transport->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 1);

        $items = iterator_to_array($this->client->paginate('products/category', Category::class), false);

        self::assertCount(1, $items);
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function paginateYieldsNothingForAnEmptyResult(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 0, totalRows: 0);

        $items = iterator_to_array($this->client->paginate('products/category', Category::class), false);

        self::assertSame([], $items);
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function paginateStopsWhenTotalPagesIsZero(): void
    {
        // totalPages 0 with a non-empty page must not loop: nextPage() is null.
        $this->transport->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 0);

        $items = iterator_to_array($this->client->paginate('products/category', Category::class), false);

        self::assertCount(1, $items);
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function paginateStopsWhenPagingIsAbsent(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'A']]);

        $items = iterator_to_array($this->client->paginate('products/category', Category::class), false);

        self::assertCount(1, $items);
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function paginateStopsOnAnEmptyPageEvenIfMorePagesAreClaimed(): void
    {
        // A server that over-reports totalPages must not spin forever.
        $this->transport
            ->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 99)
            ->pushPage([], page: 2, totalPages: 99);

        $items = iterator_to_array($this->client->paginate('products/category', Category::class), false);

        self::assertCount(1, $items);
        self::assertSame(2, $this->transport->requestCount());
    }

    #[Test]
    public function paginateStopsIfTheServerDoesNotAdvanceThePage(): void
    {
        // Every response claims page 1 of 9. Without the "next must exceed
        // current" guard this walk would never terminate.
        for ($i = 0; $i < 5; $i++) {
            $this->transport->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 9);
        }

        $items = iterator_to_array($this->client->paginate('products/category', Category::class), false);

        // Page 1 says next = 2; page 2's response still reports page 1, so
        // next = 2 <= the page we just asked for, and the walk stops.
        self::assertCount(2, $items);
        self::assertSame(2, $this->transport->requestCount());
    }

    #[Test]
    public function paginateIsLazy(): void
    {
        $this->transport
            ->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 2)
            ->pushPage([['Id' => 2, 'Name' => 'B']], page: 2, totalPages: 2);

        $generator = $this->client->paginate('products/category', Category::class);

        // Nothing is fetched until the generator is advanced.
        self::assertSame(0, $this->transport->requestCount());

        $generator->current();
        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function paginateClampsThePageSize(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        iterator_to_array($this->client->paginate('orders', Order::class, [], 5000), false);

        self::assertSame(ApiClient::MAX_PAGE_SIZE, $this->transport->lastRequest()->query['pageSize']);
    }

    #[Test]
    public function paginateKeepsTheCallersFilters(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        iterator_to_array(
            $this->client->paginate('orders', Order::class, ['shopId' => [4], 'excludeTags' => 'true']),
            false,
        );

        $query = $this->transport->lastRequest()->query;
        self::assertSame([4], $query['shopId']);
        self::assertSame('true', $query['excludeTags']);
    }

    #[Test]
    public function paginatePropagatesApiErrors(): void
    {
        $this->transport
            ->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 2)
            ->pushEnvelope(null, errorCode: 7, errorMessage: 'boom');

        $this->expectException(ApiException::class);

        iterator_to_array($this->client->paginate('products/category', Category::class), false);
    }
}
