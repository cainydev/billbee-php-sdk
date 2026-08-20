<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\TermsInfo;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;

final readonly class ProvisioningEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<TermsInfo>
     */
    public function getTermsInfo(): BillbeeResponse
    {
        return $this->client->get('automaticprovision/termsinfo', TermsInfo::class);
    }
}
