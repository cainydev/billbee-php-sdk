<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\ShipmentsEndpoint;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\ShipmentWithLabel;
use BillbeeDe\BillbeeAPI\Model\ShippingProvider;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ShipmentsEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private ShipmentsEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new ShipmentsEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function providersIsLazy(): void
    {
        $providers = $this->endpoint->providers();

        self::assertSame(0, $this->transport->requestCount());

        $this->transport->push('[{"id":1,"name":"DHL"}]');
        $providers->page();

        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function providersAcceptsABareArray(): void
    {
        $this->transport->push('[{"id":1,"name":"DHL"},{"id":2,"name":"DPD"}]');

        $providers = iterator_to_array($this->endpoint->providers(), false);

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('shipment/shippingproviders', $request->path);
        self::assertCount(2, $providers);
    }

    #[Test]
    public function providersExposesThePageEnvelopeToo(): void
    {
        $this->transport->push('[{"id":1,"name":"DHL"},{"id":2,"name":"DPD"}]');

        $response = $this->endpoint->providers()->page();

        self::assertCount(2, $response);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function shipWithLabelReturnsTheResultModel(): void
    {
        $this->transport->pushEnvelope(['OrderId' => 77, 'ShippingId' => 'S1']);

        $result = $this->endpoint->shipWithLabel(new ShipmentWithLabel(orderId: 77));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('shipment/shipwithlabel', $request->path);
        self::assertSame(77, $result->orderId);
        self::assertSame('S1', $result->shippingId);
    }
}
