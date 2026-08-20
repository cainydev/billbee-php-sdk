<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Model\Invoice;
use BillbeeDe\BillbeeAPI\Query\InvoiceQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * @extends ResourceCollection<Invoice>
 */
final class InvoiceEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'orders/invoices';
    }

    protected function model(): string
    {
        return Invoice::class;
    }

    protected function defaultQuery(): Query
    {
        return new InvoiceQuery();
    }
}
