<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\DeliveryNoteDocument;
use BillbeeDe\BillbeeAPI\Model\InvoiceDocument;
use BillbeeDe\BillbeeAPI\Model\MessageForCustomer;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Model\Shipment;
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use BillbeeDe\BillbeeAPI\Type\SendMode;
use Generator;
use InvalidArgumentException;

final readonly class OrdersEndpoint
{
    public function __construct(
        private ApiClient $client,
    ) {
    }

    /**
     * @return BillbeeResponse<Order>
     */
    public function getOrders(?OrderQuery $query = null): BillbeeResponse
    {
        return $this->client->getList('orders', Order::class, ($query ?? new OrderQuery())->toArray());
    }

    /**
     * Every order matching the query, transparently walking all pages.
     *
     * @return Generator<int, Order>
     */
    public function allOrders(?OrderQuery $query = null): Generator
    {
        $query ??= new OrderQuery();

        return $this->client->paginate('orders', Order::class, $query->toArray(), $query->getPageSize());
    }

    /**
     * @return BillbeeResponse<string>
     */
    public function getPatchableFields(): BillbeeResponse
    {
        return $this->client->getStringList('orders/PatchableFields');
    }

    /**
     * @return BillbeeResponse<Order>
     */
    public function getOrder(int $id): BillbeeResponse
    {
        return $this->client->get("orders/{$id}", Order::class);
    }

    /**
     * @return BillbeeResponse<Order>
     */
    public function getOrderByOrderNumber(string $extRef): BillbeeResponse
    {
        return $this->client->get('orders/findbyextref/' . rawurlencode($extRef), Order::class);
    }

    /**
     * @return BillbeeResponse<Order>
     */
    public function createOrder(Order $order, int $shopId): BillbeeResponse
    {
        return $this->client->post('orders', Order::class, $order, ['shopId' => $shopId]);
    }

    /**
     * @param list<string> $tags
     * @return BillbeeResponse<null>
     */
    public function addOrderTags(int $orderId, array $tags = []): BillbeeResponse
    {
        return $this->client->post("orders/{$orderId}/tags", null, ['Tags' => $tags]);
    }

    public function addOrderShipment(int $orderId, Shipment $shipment): bool
    {
        $this->client->post("orders/{$orderId}/shipment", null, $shipment);

        // A non-zero ErrorCode now raises ApiException, so reaching here is success.
        return true;
    }

    /**
     * @return BillbeeResponse<DeliveryNoteDocument>
     */
    public function createDeliveryNote(int $orderId, bool $includePdf = false): BillbeeResponse
    {
        return $this->client->post(
            "orders/CreateDeliveryNote/{$orderId}",
            DeliveryNoteDocument::class,
            query: ['includePdf' => $includePdf ? 'True' : 'False'],
        );
    }

    /**
     * @return BillbeeResponse<InvoiceDocument>
     */
    public function createInvoice(
        int $orderId,
        bool $includePdf = false,
        ?int $templateId = null,
        ?int $sendToCloudId = null,
    ): BillbeeResponse {
        return $this->client->post(
            "orders/CreateInvoice/{$orderId}",
            InvoiceDocument::class,
            query: array_filter([
                'includeInvoicePdf' => $includePdf ? 'True' : 'False',
                'templateId' => $templateId,
                'sendToCloudId' => $sendToCloudId,
            ], static fn (mixed $v): bool => $v !== null),
        );
    }

    public function sendMessage(int $orderId, MessageForCustomer $message): bool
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

        return true;
    }

    /**
     * @param list<string> $tags
     * @return BillbeeResponse<null>
     */
    public function setOrderTags(int $orderId, array $tags = []): BillbeeResponse
    {
        return $this->client->put("orders/{$orderId}/tags", null, ['Tags' => $tags]);
    }

    public function setOrderState(int $orderId, int $newState): bool
    {
        $this->client->put("orders/{$orderId}/orderstate", null, ['NewStateId' => $newState]);

        return true;
    }

    /**
     * @param array<string, mixed> $fields
     * @return BillbeeResponse<Order>
     */
    public function patchOrder(int $orderId, array $fields): BillbeeResponse
    {
        return $this->client->patch("orders/{$orderId}", Order::class, $fields);
    }
}
