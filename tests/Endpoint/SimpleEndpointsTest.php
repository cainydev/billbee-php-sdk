<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\CloudStorageEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\LayoutsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProductCustomFieldsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProvisioningEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\CloudStorage;
use BillbeeDe\BillbeeAPI\Model\CustomFieldDefinition;
use BillbeeDe\BillbeeAPI\Model\Layout;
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
    public function cloudStorages(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'Dropbox']]);

        $storages = iterator_to_array(new CloudStorageEndpoint($this->client), false);

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('cloudstorages', $request->path);
        self::assertCount(1, $storages);
    }

    #[Test]
    public function cloudStoragesIsLazy(): void
    {
        $storages = new CloudStorageEndpoint($this->client);

        self::assertSame(0, $this->transport->requestCount());

        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'Dropbox']]);
        $storages->page();

        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function layouts(): void
    {
        $this->transport->pushEnvelope([['Id' => 1, 'Name' => 'Default']]);

        $layouts = iterator_to_array(new LayoutsEndpoint($this->client), false);

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('layouts', $request->path);
        self::assertCount(1, $layouts);
    }

    #[Test]
    public function termsInfoReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['LinkToTermsWebPage' => 'https://example.test/terms']);

        $info = (new ProvisioningEndpoint($this->client))->termsInfo();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('automaticprovision/termsinfo', $request->path);
        self::assertSame('https://example.test/terms', $info->termsWebPageLink);
    }

    #[Test]
    public function customFieldDefinitionsPage(): void
    {
        $this->transport->pushPage([['Id' => 1, 'Name' => 'Colour']], page: 1, totalPages: 1);

        $response = (new ProductCustomFieldsEndpoint($this->client))->page();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('products/custom-fields', $request->path);
        self::assertSame(['page' => 1, 'pageSize' => 50], $request->query);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function customFieldDefinitionsHonourTheQuery(): void
    {
        $this->transport->pushPage([], page: 2, totalPages: 2);

        (new ProductCustomFieldsEndpoint($this->client))
            ->where((new PageQuery())->page(2)->pageSize(5))
            ->page();

        self::assertSame(['page' => 2, 'pageSize' => 5], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function customFieldDefinitionsWalkEveryPage(): void
    {
        $this->transport
            ->pushPage([['Id' => 1, 'Name' => 'A']], page: 1, totalPages: 2)
            ->pushPage([['Id' => 2, 'Name' => 'B']], page: 2, totalPages: 2);

        $definitions = iterator_to_array(new ProductCustomFieldsEndpoint($this->client), false);

        self::assertCount(2, $definitions);
    }

    #[Test]
    public function findCustomFieldDefinition(): void
    {
        $this->transport->pushEnvelope(['Id' => 7, 'Name' => 'Size']);

        $definition = (new ProductCustomFieldsEndpoint($this->client))->find(7);

        self::assertSame('products/custom-fields/7', $this->transport->lastRequest()->path);
        self::assertSame(7, $definition->id);
    }

    #[Test]
    public function findCustomFieldDefinitionOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull((new ProductCustomFieldsEndpoint($this->client))->findOrNull(7));
    }

    #[Test]
    public function findCustomFieldDefinitionRejectsANonPositiveId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ProductCustomFieldsEndpoint($this->client))->find(0);
    }
}
