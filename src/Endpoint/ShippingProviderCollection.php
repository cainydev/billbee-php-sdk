<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Model\ShippingProvider;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * The configured shipping providers, as a lazy collection.
 *
 * Returned by {@see ShipmentsEndpoint::providers()}. The API answers with a
 * bare JSON array rather than an envelope; ApiClient normalises that, and the
 * missing `Paging` block simply means the walk ends after one request.
 *
 * @extends ResourceCollection<ShippingProvider>
 */
final class ShippingProviderCollection extends ResourceCollection
{
    protected function path(): string
    {
        return 'shipment/shippingproviders';
    }

    protected function model(): string
    {
        return ShippingProvider::class;
    }

    protected function defaultQuery(): Query
    {
        return new PageQuery();
    }
}
