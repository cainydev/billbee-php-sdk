<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\SearchEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Response\SearchResult;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Type\SearchMode;
use BillbeeDe\BillbeeAPI\Type\SearchType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SearchEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private SearchEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new SearchEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function searchSendsEveryTypeByDefault(): void
    {
        $this->transport->push('{"ErrorCode":0,"Products":[],"Orders":[],"Customers":[]}');

        $this->endpoint->search('term');

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('search', $request->path);
        self::assertSame([
            'Type' => ['product', 'order', 'customer'],
            'Term' => 'term',
            'SearchMode' => SearchMode::_EXPERT->value,
        ], json_decode((string) $request->body, true));
    }

    #[Test]
    public function searchNarrowsTheTypes(): void
    {
        $this->transport->push('{"ErrorCode":0}');

        $this->endpoint->search('x', [SearchType::ORDER], SearchMode::_OR);

        $body = json_decode((string) $this->transport->lastRequest()->body, true);
        self::assertIsArray($body);
        self::assertSame(['order'], $body['Type']);
        self::assertSame(SearchMode::_OR->value, $body['SearchMode']);
    }

    #[Test]
    public function searchParsesTheThreeResultLists(): void
    {
        $this->transport->push(json_encode([
            'ErrorCode' => 0,
            'Products' => [['Id' => 1, 'ShortText' => 'p', 'SKU' => 'S1', 'Tags' => '']],
            'Orders' => [['Id' => 2, 'ExternalReference' => 'r']],
            'Customers' => [['Id' => 3, 'Name' => 'c']],
        ], JSON_THROW_ON_ERROR));

        $response = $this->endpoint->search('x');

        self::assertInstanceOf(SearchResult::class, $response->data);
        self::assertCount(1, $response->data->products);
        self::assertCount(1, $response->data->orders);
        self::assertCount(1, $response->data->customers);
        self::assertSame('S1', $response->data->products[0]->sku);
        self::assertFalse($response->data->isEmpty());
    }

    #[Test]
    public function anEmptySearchResult(): void
    {
        $this->transport->push('{"ErrorCode":0}');

        $response = $this->endpoint->search('nothing');

        self::assertInstanceOf(SearchResult::class, $response->data);
        self::assertTrue($response->data->isEmpty());
    }
}
