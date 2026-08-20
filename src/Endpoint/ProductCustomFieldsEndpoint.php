<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CustomFieldDefinition;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Query\Query;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use Generator;
use InvalidArgumentException;

final readonly class ProductCustomFieldsEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<CustomFieldDefinition>
     */
    public function getCustomFieldDefinitions(?Query $query = null): BillbeeResponse
    {
        return $this->client->getList(
            'products/custom-fields',
            CustomFieldDefinition::class,
            ($query ?? new PageQuery())->toArray(),
        );
    }

    /**
     * @return Generator<int, CustomFieldDefinition>
     */
    public function allCustomFieldDefinitions(?Query $query = null): Generator
    {
        $query ??= new PageQuery();

        return $this->client->paginate(
            'products/custom-fields',
            CustomFieldDefinition::class,
            $query->toArray(),
            $query->getPageSize(),
        );
    }

    /**
     * @return BillbeeResponse<CustomFieldDefinition>
     */
    public function getCustomFieldDefinition(int $id): BillbeeResponse
    {
        if ($id < 1) {
            throw new InvalidArgumentException("Expected a positive id, got {$id}.");
        }

        return $this->client->get("products/custom-fields/{$id}", CustomFieldDefinition::class);
    }
}
