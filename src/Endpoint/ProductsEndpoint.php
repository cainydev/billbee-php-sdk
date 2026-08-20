<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Model\Category;
use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Model\Stock;
use BillbeeDe\BillbeeAPI\Model\StockCode;
use BillbeeDe\BillbeeAPI\Model\StockUpdateResult;
use BillbeeDe\BillbeeAPI\Query\ProductQuery;
use BillbeeDe\BillbeeAPI\Query\Query;
use BillbeeDe\BillbeeAPI\Type\ProductLookupBy;

/**
 * @extends ResourceCollection<Product>
 */
final class ProductsEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'products';
    }

    protected function model(): string
    {
        return Product::class;
    }

    protected function defaultQuery(): Query
    {
        return new ProductQuery();
    }

    /**
     * @throws NotFoundException when nothing matches the lookup.
     */
    public function find(int|string $productId, ProductLookupBy $lookupBy = ProductLookupBy::ID): Product
    {
        return self::unwrap(
            $this->client->get(
                'products/' . rawurlencode((string) $productId),
                Product::class,
                ['lookupBy' => $lookupBy->value],
            ),
            'product',
            $productId,
        );
    }

    /**
     * {@see self::find()} without the try/catch: null instead of a 404.
     */
    public function findOrNull(int|string $productId, ProductLookupBy $lookupBy = ProductLookupBy::ID): ?Product
    {
        try {
            return $this->find($productId, $lookupBy);
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * Every product category. Not paged by the API.
     *
     * @return list<Category>
     */
    public function categories(): array
    {
        return $this->client->getList('products/category', Category::class)->all();
    }

    /**
     * The product field names `patch()` accepts.
     *
     * @return list<string>
     */
    public function patchableFields(): array
    {
        return $this->client->getStringList('products/PatchableFields')->all();
    }

    public function create(Product $product): Product
    {
        return self::unwrap($this->client->post('products', Product::class, $product), 'product');
    }

    /**
     * @param array<string, mixed> $fields Field name => new value; the names
     *                                     come from {@see self::patchableFields()}.
     */
    public function patch(int $productId, array $fields): Product
    {
        return self::unwrap(
            $this->client->patch("products/{$productId}", Product::class, $fields),
            'product',
            $productId,
        );
    }

    public function delete(int $productId): void
    {
        $this->client->delete("products/{$productId}");
    }

    public function updateStock(Stock $stock): StockUpdateResult
    {
        return self::unwrap(
            $this->client->post('products/updatestock', StockUpdateResult::class, $stock),
            'stock update result',
        );
    }

    /**
     * @param list<Stock> $stocks
     * @return list<StockUpdateResult>
     */
    public function updateStockMultiple(array $stocks): array
    {
        return $this->client
            ->postList('products/updatestockmultiple', StockUpdateResult::class, $stocks)
            ->all();
    }

    public function updateStockCode(StockCode $stockCode): StockUpdateResult
    {
        return self::unwrap(
            $this->client->post('products/updatestockcode', StockUpdateResult::class, $stockCode),
            'stock update result',
        );
    }
}
