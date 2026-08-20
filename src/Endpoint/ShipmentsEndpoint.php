<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\ShipmentWithLabel;
use BillbeeDe\BillbeeAPI\Model\ShipmentWithLabelResult;

/**
 * Not a collection: its one read is a nested list and its one write is an RPC.
 */
final readonly class ShipmentsEndpoint
{
    use UnwrapsModels;

    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * The configured shipping providers, as a lazy collection. Issues no
     * request until iterated.
     */
    public function providers(): ShippingProviderCollection
    {
        return new ShippingProviderCollection($this->client);
    }

    /**
     * Ship an order and get the created label back.
     *
     * @throws NotFoundException when the API answers without a result payload.
     */
    public function shipWithLabel(ShipmentWithLabel $shipment): ShipmentWithLabelResult
    {
        return self::unwrap(
            $this->client->post('shipment/shipwithlabel', ShipmentWithLabelResult::class, $shipment),
            'shipment result',
        );
    }
}
