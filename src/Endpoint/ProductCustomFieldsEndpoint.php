<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Model\CustomFieldDefinition;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Query\Query;
use InvalidArgumentException;

/**
 * @extends ResourceCollection<CustomFieldDefinition>
 */
final class ProductCustomFieldsEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'products/custom-fields';
    }

    protected function model(): string
    {
        return CustomFieldDefinition::class;
    }

    protected function defaultQuery(): Query
    {
        return new PageQuery();
    }

    /**
     * @throws NotFoundException when no definition has this id.
     */
    public function find(int $id): CustomFieldDefinition
    {
        if ($id < 1) {
            throw new InvalidArgumentException("Expected a positive id, got {$id}.");
        }

        return self::unwrap(
            $this->client->get("products/custom-fields/{$id}", CustomFieldDefinition::class),
            'custom field definition',
            $id,
        );
    }

    /**
     * {@see self::find()} without the try/catch: null instead of a 404.
     */
    public function findOrNull(int $id): ?CustomFieldDefinition
    {
        try {
            return $this->find($id);
        } catch (NotFoundException) {
            return null;
        }
    }
}
