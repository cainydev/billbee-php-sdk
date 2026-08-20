<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Model\Layout;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * @extends ResourceCollection<Layout>
 */
final class LayoutsEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'layouts';
    }

    protected function model(): string
    {
        return Layout::class;
    }

    protected function defaultQuery(): Query
    {
        return new PageQuery();
    }
}
