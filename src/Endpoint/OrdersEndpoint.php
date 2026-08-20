<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Model\DeliveryNoteDocument;
use BillbeeDe\BillbeeAPI\Model\InvoiceDocument;
use BillbeeDe\BillbeeAPI\Model\MessageForCustomer;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Model\Shipment;
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Query\Query;
use BillbeeDe\BillbeeAPI\Type\OrderState;
use BillbeeDe\BillbeeAPI\Type\SendMode;
use InvalidArgumentException;

/**
 * @extends ResourceCollection<Order>
 */
final class OrdersEndpoint extends ResourceCollection
{
    protected function path(): string
    {
        return 'orders';
    }

    protected function model(): string
    {
        return Order::class;
    }

    protected function defaultQuery(): Query
    {
        return new OrderQuery();
    }

    /**
     * The order field names `patch()` accepts.
     *
     * @return list<string>
     */
    public function patchableFields(): array
    {
        return $this->client->getStringList('orders/PatchableFields')->all();
    }

    /**
     * @throws NotFoundException when no order has this id.
     */
    public function find(int $id): Order
    {
        return self::unwrap($this->client->get("orders/{$id}", Order::class), 'order', $id);
    }

    /**
     * {@see self::find()} without the try/catch: null instead of a 404.
     */
    public function findOrNull(int $id): ?Order
    {
        try {
            return $this->find($id);
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * Look an order up by the external reference its shop assigned it.
     *
     * @throws NotFoundException when no order carries this reference.
     */
    public function findByNumber(string $extRef): Order
    {
        $path = 'orders/findbyextref/' . rawurlencode($extRef);

        return self::unwrap($this->client->get($path, Order::class), 'order', $extRef);
    }

    public function findByNumberOrNull(string $extRef): ?Order
    {
        try {
            return $this->findByNumber($extRef);
        } catch (NotFoundException) {
            return null;
        }
    }

    public function create(Order $order, int $shopId): Order
    {
        return self::unwrap($this->client->post('orders', Order::class, $order, ['shopId' => $shopId]), 'order');
    }

    /**
     * @param array<string, mixed> $fields Field name => new value; the names
     *                                     come from {@see self::patchableFields()}.
     */
    public function patch(int $orderId, array $fields): Order
    {
        return self::unwrap($this->client->patch("orders/{$orderId}", Order::class, $fields), 'order', $orderId);
    }

    public function addTags(int $orderId, string ...$tags): void
    {
        $this->client->post("orders/{$orderId}/tags", null, ['Tags' => array_values($tags)]);
    }

    public function setTags(int $orderId, string ...$tags): void
    {
        $this->client->put("orders/{$orderId}/tags", null, ['Tags' => array_values($tags)]);
    }

    public function setState(int $orderId, OrderState $state): void
    {
        $this->client->put("orders/{$orderId}/orderstate", null, ['NewStateId' => $state->value]);
    }

    public function addShipment(int $orderId, Shipment $shipment): void
    {
        $this->client->post("orders/{$orderId}/shipment", null, $shipment);
    }

    public function createDeliveryNote(int $orderId, bool $includePdf = false): DeliveryNoteDocument
    {
        return self::unwrap(
            $this->client->post(
                "orders/CreateDeliveryNote/{$orderId}",
                DeliveryNoteDocument::class,
                // Capitalised for the .NET backend's bool parser; 'true' is rejected.
                query: ['includePdf' => $includePdf ? 'True' : 'False'],
            ),
            'delivery note',
            $orderId,
        );
    }

    public function createInvoice(
        int $orderId,
        bool $includePdf = false,
        ?int $templateId = null,
        ?int $sendToCloudId = null,
    ): InvoiceDocument {
        return self::unwrap(
            $this->client->post(
                "orders/CreateInvoice/{$orderId}",
                InvoiceDocument::class,
                // Capitalised for the .NET backend's bool parser; 'true' is rejected.
                query: array_filter([
                    'includeInvoicePdf' => $includePdf ? 'True' : 'False',
                    'templateId' => $templateId,
                    'sendToCloudId' => $sendToCloudId,
                ], static fn (mixed $v): bool => $v !== null),
            ),
            'invoice',
            $orderId,
        );
    }

    public function sendMessage(int $orderId, MessageForCustomer $message): void
    {
        if ($message->subject === []) {
            throw new InvalidArgumentException('You have to specify a message subject.');
        }

        if ($message->body === []) {
            throw new InvalidArgumentException('You have to specify a message body.');
        }

        if ($message->sendMode === SendMode::EXTERNAL_EMAIL && $message->alternativeEmailAddress === '') {
            throw new InvalidArgumentException(
                'With sendMode EXTERNAL_EMAIL you must specify an alternativeEmailAddress.',
            );
        }

        $this->client->post("orders/{$orderId}/send-message", null, $message);
    }
}
