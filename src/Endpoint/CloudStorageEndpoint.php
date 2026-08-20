<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Model\CloudStorage;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * @extends ResourceCollection<CloudStorage>
 */
final class CloudStorageEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'cloudstorages';
    }

    protected function model(): string
    {
        return CloudStorage::class;
    }

    protected function defaultQuery(): Query
    {
        return new PageQuery();
    }
}
