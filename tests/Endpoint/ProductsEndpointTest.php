<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\ProductsEndpoint;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Category;
use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Model\Stock;
use BillbeeDe\BillbeeAPI\Model\StockCode;
use BillbeeDe\BillbeeAPI\Model\StockUpdateResult;
use BillbeeDe\BillbeeAPI\Query\ProductQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Type\ProductLookupBy;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductsEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private ProductsEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new ProductsEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function pageWithDefaults(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->page();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
    }

    #[Test]
    public function whereAppliesTheFilters(): void
    {
        $this->transport->pushPage([], page: 2, totalPages: 2);

        $this->endpoint->where(
            (new ProductQuery())->page(2)->pageSize(10)->minCreatedAt(new DateTimeImmutable('2020-10-01T00:00:00+00:00')),
        )->page();

        self::assertSame([
            'page' => 2,
            'pageSize' => 10,
            'minCreatedAt' => '2020-10-01T00:00:00+00:00',
        ], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function iteratingWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1], ['Id' => 2]], page: 1, totalPages: 2)
            ->pushPage([['Id' => 3]], page: 2, totalPages: 2);

        $products = iterator_to_array($this->endpoint, false);

        self::assertCount(3, $products);
    }

    #[Test]
    public function findById(): void
    {
        $this->transport->pushEnvelope(['Id' => 4711]);

        $product = $this->endpoint->find(4711);

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products/4711', $request->path);
        self::assertSame(['lookupBy' => 'id'], $request->query);
        self::assertSame(4711, $product->id);
    }

    #[Test]
    public function findByEan(): void
    {
        $this->transport->pushEnvelope(['Id' => 1]);

        $this->endpoint->find('1234', ProductLookupBy::EAN);

        $request = $this->transport->lastRequest();
        self::assertSame('products/1234', $request->path);
        self::assertSame(['lookupBy' => 'ean'], $request->query);
    }

    #[Test]
    public function findThrowsOnA404(): void
    {
        $this->transport->pushNotFound();

        $this->expectException(NotFoundException::class);

        $this->endpoint->find(1);
    }

    #[Test]
    public function findOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findOrNull(1));
    }

    #[Test]
    public function findOrNullKeepsTheLookupMode(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findOrNull('1234', ProductLookupBy::EAN));
        self::assertSame(['lookupBy' => 'ean'], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function categories(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'A']]);

        $categories = $this->endpoint->categories();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products/category', $request->path);
        self::assertCount(1, $categories);
    }

    #[Test]
    public function patchableFields(): void
    {
        $this->transport->pushEnvelope(['Title', 'Price']);

        $fields = $this->endpoint->patchableFields();

        self::assertSame('products/PatchableFields', $this->transport->lastRequest()->path);
        self::assertSame(['Title', 'Price'], $fields);
    }

    #[Test]
    public function updateStockReturnsTheResultModel(): void
    {
        $this->transport->pushEnvelope(['SKU' => '4711', 'CurrentStock' => 5.0]);

        $result = $this->endpoint->updateStock(new Stock('4711', 1234, '0'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products/updatestock', $request->path);
        self::assertInstanceOf(StockUpdateResult::class, $result);
        self::assertSame('4711', $result->sku);
    }

    #[Test]
    public function updateStockMultipleReturnsAList(): void
    {
        $this->transport->pushEnvelope([['SKU' => '4711'], ['SKU' => '1234']]);

        $results = $this->endpoint->updateStockMultiple([
            new Stock('4711', 1234, '0'),
            new Stock('1234', 500, '600'),
        ]);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products/updatestockmultiple', $request->path);
        self::assertCount(2, $results);

        $body = json_decode((string) $request->body, true);
        self::assertIsArray($body);
        self::assertCount(2, $body);
    }

    #[Test]
    public function updateStockCode(): void
    {
        $this->transport->pushEnvelope(['SKU' => '1234']);

        $result = $this->endpoint->updateStockCode(new StockCode(sku: '1234', stockId: 1234, stockCode: '54321'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products/updatestockcode', $request->path);
        self::assertSame('1234', $result->sku);
    }

    #[Test]
    public function createReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['Id' => 1]);

        $product = $this->endpoint->create(new Product());

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products', $request->path);
        self::assertNotNull($request->body);
        self::assertSame(1, $product->id);
    }

    #[Test]
    public function patchReturnsTheUpdatedModel(): void
    {
        $this->transport->pushEnvelope(['Id' => 1234]);

        $product = $this->endpoint->patch(1234, ['Title' => 'x']);

        $request = $this->transport->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('products/1234', $request->path);
        self::assertSame(['Title' => 'x'], json_decode((string) $request->body, true));
        self::assertSame(1234, $product->id);
    }

    #[Test]
    public function delete(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->delete(1234);

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('products/1234', $request->path);
    }
}
