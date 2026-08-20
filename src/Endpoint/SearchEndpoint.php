<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use BillbeeDe\BillbeeAPI\Response\SearchResult;
use BillbeeDe\BillbeeAPI\Type\SearchMode;
use BillbeeDe\BillbeeAPI\Type\SearchType;

final readonly class SearchEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @param list<SearchType> $type
     * @return BillbeeResponse<SearchResult>
     */
    public function search(
        string $term,
        array $type = [SearchType::PRODUCT, SearchType::ORDER, SearchType::CUSTOMER],
        SearchMode $searchMode = SearchMode::_EXPERT,
    ): BillbeeResponse {
        return $this->client->postEnvelope('search', SearchResult::class, [
            'Type' => array_map(static fn (SearchType $t): string => $t->value, $type),
            'Term' => $term,
            'SearchMode' => $searchMode->value,
        ]);
    }
}
