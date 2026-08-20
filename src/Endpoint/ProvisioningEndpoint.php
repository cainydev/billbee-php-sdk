<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\TermsInfo;

/**
 * Not a collection: a single scalar read.
 */
final readonly class ProvisioningEndpoint
{
    use UnwrapsModels;

    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @throws NotFoundException when the API answers without a payload.
     */
    public function termsInfo(): TermsInfo
    {
        return self::unwrap(
            $this->client->get('automaticprovision/termsinfo', TermsInfo::class),
            'terms info',
        );
    }
}
