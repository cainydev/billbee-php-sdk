<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Invoice;
use BillbeeDe\BillbeeAPI\Query\InvoiceQuery;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use Generator;

final readonly class InvoiceEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<Invoice>
     */
    public function getInvoices(?InvoiceQuery $query = null): BillbeeResponse
    {
        return $this->client->getList('orders/invoices', Invoice::class, ($query ?? new InvoiceQuery())->toArray());
    }

    /**
     * @return Generator<int, Invoice>
     */
    public function allInvoices(?InvoiceQuery $query = null): Generator
    {
        $query ??= new InvoiceQuery();

        return $this->client->paginate('orders/invoices', Invoice::class, $query->toArray(), $query->getPageSize());
    }
}
