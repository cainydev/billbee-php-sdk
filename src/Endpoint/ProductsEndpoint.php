<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Category;
use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Model\Stock;
use BillbeeDe\BillbeeAPI\Model\StockCode;
use BillbeeDe\BillbeeAPI\Model\StockUpdateResult;
use BillbeeDe\BillbeeAPI\Query\ProductQuery;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use BillbeeDe\BillbeeAPI\Type\ProductLookupBy;
use Generator;

final readonly class ProductsEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<Product>
     */
    public function getProducts(?ProductQuery $query = null): BillbeeResponse
    {
        return $this->client->getList('products', Product::class, ($query ?? new ProductQuery())->toArray());
    }

    /**
     * @return Generator<int, Product>
     */
    public function allProducts(?ProductQuery $query = null): Generator
    {
        $query ??= new ProductQuery();

        return $this->client->paginate('products', Product::class, $query->toArray(), $query->getPageSize());
    }

    /**
     * @return BillbeeResponse<Product>
     */
    public function getProduct(int|string $productId, ProductLookupBy $lookupBy = ProductLookupBy::ID): BillbeeResponse
    {
        return $this->client->get(
            'products/' . rawurlencode((string) $productId),
            Product::class,
            ['lookupBy' => $lookupBy->value],
        );
    }

    /**
     * @return BillbeeResponse<Category>
     */
    public function getCategories(): BillbeeResponse
    {
        return $this->client->getList('products/category', Category::class);
    }

    /**
     * @return BillbeeResponse<string>
     */
    public function getPatchableProductFields(): BillbeeResponse
    {
        return $this->client->getStringList('products/PatchableFields');
    }

    /**
     * @return BillbeeResponse<StockUpdateResult>
     */
    public function updateStock(Stock $stockModel): BillbeeResponse
    {
        return $this->client->post('products/updatestock', StockUpdateResult::class, $stockModel);
    }

    /**
     * @param list<Stock> $stockModels
     * @return BillbeeResponse<StockUpdateResult>
     */
    public function updateStockMultiple(array $stockModels): BillbeeResponse
    {
        return $this->client->postList('products/updatestockmultiple', StockUpdateResult::class, $stockModels);
    }

    /**
     * @return BillbeeResponse<StockUpdateResult>
     */
    public function updateStockCode(StockCode $stockCodeModel): BillbeeResponse
    {
        return $this->client->post('products/updatestockcode', StockUpdateResult::class, $stockCodeModel);
    }

    /**
     * @return BillbeeResponse<Product>
     */
    public function createProduct(Product $product): BillbeeResponse
    {
        return $this->client->post('products', Product::class, $product);
    }

    /**
     * @param array<string, mixed> $fields
     * @return BillbeeResponse<Product>
     */
    public function patchProduct(int $productId, array $fields): BillbeeResponse
    {
        return $this->client->patch("products/{$productId}", Product::class, $fields);
    }

    public function deleteProduct(int $productId): void
    {
        $this->client->delete("products/{$productId}");
    }
}
