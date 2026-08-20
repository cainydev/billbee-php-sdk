<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\WebHook;
use BillbeeDe\BillbeeAPI\Model\WebHookFilter;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use InvalidArgumentException;

final readonly class WebHooksEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<WebHook>
     */
    public function getWebHooks(): BillbeeResponse
    {
        return $this->client->getList('webhooks', WebHook::class);
    }

    /**
     * @return BillbeeResponse<WebHook>
     */
    public function getWebHook(string $id): BillbeeResponse
    {
        return $this->client->get('webhooks/' . rawurlencode($id), WebHook::class);
    }

    /**
     * @return BillbeeResponse<WebHookFilter>
     */
    public function getWebHookFilters(): BillbeeResponse
    {
        return $this->client->getList('webhooks/filters', WebHookFilter::class);
    }

    /**
     * @return BillbeeResponse<WebHook>
     */
    public function createWebHook(WebHook $webHook): BillbeeResponse
    {
        return $this->client->post('webhooks', WebHook::class, $webHook);
    }

    public function updateWebHook(WebHook $webHook): bool
    {
        $id = self::requireId($webHook);

        $this->client->put('webhooks/' . rawurlencode($id), null, $webHook);

        return true;
    }

    public function deleteAllWebHooks(): bool
    {
        $this->client->delete('webhooks');

        return true;
    }

    public function deleteWebHookById(string $id): bool
    {
        if ($id === '') {
            throw new InvalidArgumentException('The id of the webHook cannot be empty.');
        }

        $this->client->delete('webhooks/' . rawurlencode($id));

        return true;
    }

    public function deleteWebHook(WebHook $webHook): bool
    {
        return $this->deleteWebHookById(self::requireId($webHook));
    }

    private static function requireId(WebHook $webHook): string
    {
        if ($webHook->id === null || $webHook->id === '') {
            throw new InvalidArgumentException('The id of the webHook cannot be empty.');
        }

        return $webHook->id;
    }
}
