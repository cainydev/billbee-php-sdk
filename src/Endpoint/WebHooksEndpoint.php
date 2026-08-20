<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Model\WebHook;
use BillbeeDe\BillbeeAPI\Model\WebHookFilter;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Query\Query;
use InvalidArgumentException;

/**
 * @extends ResourceCollection<WebHook>
 */
final class WebHooksEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'webhooks';
    }

    protected function model(): string
    {
        return WebHook::class;
    }

    protected function defaultQuery(): Query
    {
        return new PageQuery();
    }

    /**
     * @throws NotFoundException when no webhook has this id.
     */
    public function find(string $id): WebHook
    {
        return self::unwrap(
            $this->client->get('webhooks/' . rawurlencode($id), WebHook::class),
            'webhook',
            $id,
        );
    }

    /**
     * {@see self::find()} without the try/catch: null instead of a 404.
     */
    public function findOrNull(string $id): ?WebHook
    {
        try {
            return $this->find($id);
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * The filter names a webhook may subscribe to. Not paged by the API.
     *
     * @return list<WebHookFilter>
     */
    public function filters(): array
    {
        return $this->client->getList('webhooks/filters', WebHookFilter::class)->all();
    }

    public function create(WebHook $webHook): WebHook
    {
        return self::unwrap($this->client->post('webhooks', WebHook::class, $webHook), 'webhook');
    }

    public function update(WebHook $webHook): void
    {
        $this->client->put('webhooks/' . rawurlencode(self::idOf($webHook)), null, $webHook);
    }

    /**
     * Delete one webhook, by model or by bare id.
     */
    public function delete(WebHook|string $webHook): void
    {
        $id = $webHook instanceof WebHook ? self::idOf($webHook) : $webHook;

        if ($id === '') {
            throw new InvalidArgumentException('The id of the webHook cannot be empty.');
        }

        $this->client->delete('webhooks/' . rawurlencode($id));
    }

    public function deleteAll(): void
    {
        $this->client->delete('webhooks');
    }

    private static function idOf(WebHook $webHook): string
    {
        if ($webHook->id === null || $webHook->id === '') {
            throw new InvalidArgumentException('The id of the webHook cannot be empty.');
        }

        return $webHook->id;
    }
}
