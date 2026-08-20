<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\CloudStorageEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\LayoutsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProductCustomFieldsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProvisioningEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CustomFieldDefinition;
use BillbeeDe\BillbeeAPI\Model\TermsInfo;
use BillbeeDe\BillbeeAPI\Query\PageQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The endpoints with a single call each.
 */
final class SimpleEndpointsTest extends TestCase
{
    private FakeTransport $transport;

    private ApiClient $client;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->client = new ApiClient($this->transport, SerializerFactory::default());
    }

    #[Test]
    public function getCloudStorages(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'Dropbox']]);

        $response = (new CloudStorageEndpoint($this->client))->getCloudStorages();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('cloudstorages', $request->path);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function getLayouts(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'Default']]);

        $response = (new LayoutsEndpoint($this->client))->getLayouts();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('layouts', $request->path);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function getTermsInfo(): void
    {
        $this->transport->pushEnvelope(['LinkToTermsWebPage' => 'https://example.test/terms']);

        $response = (new ProvisioningEndpoint($this->client))->getTermsInfo();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('automaticprovision/termsinfo', $request->path);
        self::assertInstanceOf(TermsInfo::class, $response->data);
        self::assertSame('https://example.test/terms', $response->data->termsWebPageLink);
    }

    #[Test]
    public function getCustomFieldDefinitions(): void
    {
        $this->transport->pushPage([['Id' => 1, 'Name' => 'Colour']], page: 1, totalPages: 1);

        $response = (new ProductCustomFieldsEndpoint($this->client))->getCustomFieldDefinitions();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products/custom-fields', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function getCustomFieldDefinitionsHonoursTheQuery(): void
    {
        $this->transport->pushPage([], page: 2, totalPages: 2);

        (new ProductCustomFieldsEndpoint($this->client))
            ->getCustomFieldDefinitions((new PageQuery())->page(2)->pageSize(5));

        self::assertSame(['page' => 2, 'pageSize' => 5], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function allCustomFieldDefinitionsWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 2)
            ->pushPage([['Id' => 2, 'Name' => 'B']], page: 2, totalPages: 2);

        $definitions = iterator_to_array(
            (new ProductCustomFieldsEndpoint($this->client))->allCustomFieldDefinitions(),
            false,
        );

        self::assertCount(2, $definitions);
    }

    #[Test]
    public function getCustomFieldDefinition(): void
    {
        $this->transport->pushEnvelope(['Id' => 7, 'Name' => 'Size']);

        $response = (new ProductCustomFieldsEndpoint($this->client))->getCustomFieldDefinition(7);

        self::assertSame('products/custom-fields/7', $this->transport->lastRequest()->path);
        self::assertInstanceOf(CustomFieldDefinition::class, $response->data);
    }

    #[Test]
    public function getCustomFieldDefinitionRejectsANonPositiveId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ProductCustomFieldsEndpoint($this->client))->getCustomFieldDefinition(0);
    }
}
