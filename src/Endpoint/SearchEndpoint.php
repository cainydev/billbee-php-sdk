<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Response\SearchResult;
use BillbeeDe\BillbeeAPI\Type\SearchMode;
use BillbeeDe\BillbeeAPI\Type\SearchType;

/**
 * Not a collection: the payload is three parallel typed lists, not one `Data`
 * block, so it has no page to walk.
 */
final readonly class SearchEndpoint
{
    use UnwrapsModels;

    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @param list<SearchType> $type Which resources to search; defaults to all three.
     * @throws NotFoundException when the API answers without a payload.
     */
    public function search(
        string $term,
        array $type = [SearchType::PRODUCT, SearchType::ORDER, SearchType::CUSTOMER],
        SearchMode $searchMode = SearchMode::_EXPERT,
    ): SearchResult {
        return self::unwrap(
            $this->client->postEnvelope('search', SearchResult::class, [
                'Type' => array_map(static fn (SearchType $t): string => $t->value, $type),
                'Term' => $term,
                'SearchMode' => $searchMode->value,
            ]),
            'search result',
        );
    }
}
