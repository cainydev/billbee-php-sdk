<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\ShipmentWithLabel;
use BillbeeDe\BillbeeAPI\Model\ShipmentWithLabelResult;
use BillbeeDe\BillbeeAPI\Model\ShippingProvider;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;

final readonly class ShipmentsEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * Returns a bare JSON array rather than an envelope; ApiClient normalises it.
     *
     * @return BillbeeResponse<ShippingProvider>
     */
    public function getShippingProviders(): BillbeeResponse
    {
        return $this->client->getList('shipment/shippingproviders', ShippingProvider::class);
    }

    /**
     * @return BillbeeResponse<ShipmentWithLabelResult>
     */
    public function shipWithLabel(ShipmentWithLabel $shipment): BillbeeResponse
    {
        return $this->client->post('shipment/shipwithlabel', ShipmentWithLabelResult::class, $shipment);
    }
}
