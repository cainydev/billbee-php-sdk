<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Response;

use BillbeeDe\BillbeeAPI\Model\Search\CustomerResult;
use BillbeeDe\BillbeeAPI\Model\Search\OrderResult;
use BillbeeDe\BillbeeAPI\Model\Search\ProductResult;

/**
 * The search endpoint answers with three parallel typed lists rather than one
 * `Data` payload, so it gets its own result type instead of BillbeeResponse<T>.
 */
final readonly class SearchResult
{
    /**
     * @param list<ProductResult> $products
     * @param list<OrderResult> $orders
     * @param list<CustomerResult> $customers
     */
    public function __construct(
        public array $products = [],
        public array $orders = [],
        public array $customers = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->products === [] && $this->orders === [] && $this->customers === [];
    }
}
