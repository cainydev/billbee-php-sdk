<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\Layout;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;

final readonly class LayoutsEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<Layout>
     */
    public function getLayouts(): BillbeeResponse
    {
        return $this->client->getList('layouts', Layout::class);
    }
}
