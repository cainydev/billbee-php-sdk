<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CloudStorage;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;

final readonly class CloudStorageEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<CloudStorage>
     */
    public function getCloudStorages(): BillbeeResponse
    {
        return $this->client->getList('cloudstorages', CloudStorage::class);
    }
}
