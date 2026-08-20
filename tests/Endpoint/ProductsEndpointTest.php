<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\ProductsEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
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
    public function getProductsWithDefaults(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->getProducts();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
    }

    #[Test]
    public function getProductsWithFilters(): void
    {
        $this->transport->pushPage([], page: 2, totalPages: 2);

        $this->endpoint->getProducts(
            (new ProductQuery())->page(2)->pageSize(10)->minCreatedAt(new DateTimeImmutable('2020-10-01T00:00:00+00:00')),
        );

        self::assertSame([
            'page' => 2,
            'pageSize' => 10,
            'minCreatedAt' => '2020-10-01T00:00:00+00:00',
        ], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function allProductsWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1], ['Id' => 2]], page: 1, totalPages: 2)
            ->pushPage([['Id' => 3]], page: 2, totalPages: 2);

        $products = iterator_to_array($this->endpoint->allProducts(), false);

        self::assertCount(3, $products);
        self::assertNotEmpty($products);
    }

    #[Test]
    public function getProductById(): void
    {
        $this->transport->pushEnvelope(['Id' => 4711]);

        $this->endpoint->getProduct(4711);

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products/4711', $request->path);
        self::assertSame(['lookupBy' => 'id'], $request->query);
    }

    #[Test]
    public function getProductByEan(): void
    {
        $this->transport->pushEnvelope(['Id' => 1]);

        $this->endpoint->getProduct('1234', ProductLookupBy::EAN);

        $request = $this->transport->lastRequest();
        self::assertSame('products/1234', $request->path);
        self::assertSame(['lookupBy' => 'ean'], $request->query);
    }

    #[Test]
    public function getCategories(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'A']]);

        $response = $this->endpoint->getCategories();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products/category', $request->path);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function getPatchableProductFields(): void
    {
        $this->transport->pushEnvelope(['Title', 'Price']);

        $response = $this->endpoint->getPatchableProductFields();

        self::assertSame('products/PatchableFields', $this->transport->lastRequest()->path);
        self::assertSame(['Title', 'Price'], $response->all());
    }

    #[Test]
    public function updateStock(): void
    {
        $this->transport->pushEnvelope(['SKU' => '4711', 'CurrentStock' => 5.0]);

        $response = $this->endpoint->updateStock(new Stock('4711', 1234, '0'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products/updatestock', $request->path);
        self::assertInstanceOf(StockUpdateResult::class, $response->data);
        self::assertSame('4711', $response->data->sku);
    }

    #[Test]
    public function updateStockMultipleReturnsAList(): void
    {
        $this->transport->pushEnvelope([['SKU' => '4711'], ['SKU' => '1234']]);

        $response = $this->endpoint->updateStockMultiple([
            new Stock('4711', 1234, '0'),
            new Stock('1234', 500, '600'),
        ]);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products/updatestockmultiple', $request->path);
        self::assertCount(2, $response);
        self::assertNotEmpty($response->all());

        $body = json_decode((string) $request->body, true);
        self::assertIsArray($body);
        self::assertCount(2, $body);
    }

    #[Test]
    public function updateStockCode(): void
    {
        $this->transport->pushEnvelope(['SKU' => '1234']);

        $this->endpoint->updateStockCode(new StockCode(sku: '1234', stockId: 1234, stockCode: '54321'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products/updatestockcode', $request->path);
    }

    #[Test]
    public function createProduct(): void
    {
        $this->transport->pushEnvelope(['Id' => 1]);

        $this->endpoint->createProduct(new Product());

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('products', $request->path);
        self::assertNotNull($request->body);
    }

    #[Test]
    public function patchProduct(): void
    {
        $this->transport->pushEnvelope(['Id' => 1234]);

        $this->endpoint->patchProduct(1234, ['Title' => 'x']);

        $request = $this->transport->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('products/1234', $request->path);
        self::assertSame(['Title' => 'x'], json_decode((string) $request->body, true));
    }

    #[Test]
    public function deleteProduct(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->deleteProduct(1234);

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('products/1234', $request->path);
    }
}
