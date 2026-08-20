<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Event;
use BillbeeDe\BillbeeAPI\Query\EventQuery;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use Generator;

final readonly class EventsEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<Event>
     */
    public function getEvents(?EventQuery $query = null): BillbeeResponse
    {
        return $this->client->getList('events', Event::class, ($query ?? new EventQuery())->toArray());
    }

    /**
     * @return Generator<int, Event>
     */
    public function allEvents(?EventQuery $query = null): Generator
    {
        $query ??= new EventQuery();

        return $this->client->paginate('events', Event::class, $query->toArray(), $query->getPageSize());
    }
}
