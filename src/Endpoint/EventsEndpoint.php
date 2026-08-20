<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Model\Event;
use BillbeeDe\BillbeeAPI\Query\EventQuery;
use BillbeeDe\BillbeeAPI\Query\Query;

/**
 * @extends ResourceCollection<Event>
 */
final class EventsEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'events';
    }

    protected function model(): string
    {
        return Event::class;
    }

    protected function defaultQuery(): Query
    {
        return new EventQuery();
    }
}
