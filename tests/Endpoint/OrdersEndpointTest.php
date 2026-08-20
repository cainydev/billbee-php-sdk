<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\OrdersEndpoint;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\MessageForCustomer;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Model\Shipment;
use BillbeeDe\BillbeeAPI\Model\TranslatableText;
use BillbeeDe\BillbeeAPI\Query\OrderQuery;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Type\ArticleSource;
use BillbeeDe\BillbeeAPI\Type\OrderState;
use BillbeeDe\BillbeeAPI\Type\SendMode;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrdersEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private OrdersEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new OrdersEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function getOrdersUsesTheDefaultQuery(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->getOrders();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('orders', $request->path);
        self::assertSame([
            'page' => 1,
            'pageSize' => 50,
            'articleTitleSource' => ArticleSource::ORDER_POSITION->value,
        ], $request->query);
    }

    #[Test]
    public function orderStatesAcceptsEnumsAndMatchesOrderStateIds(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);
        $this->endpoint->getOrders((new OrderQuery())->orderStates(OrderState::PAID, OrderState::SHIPPED));
        $viaEnum = $this->transport->lastRequest()->query;

        $this->transport->pushPage([], page: 1, totalPages: 1);
        $this->endpoint->getOrders((new OrderQuery())->orderStateIds(3, 4));
        $viaInt = $this->transport->lastRequest()->query;

        self::assertSame([3, 4], $viaEnum['orderStateId']);
        self::assertSame($viaInt, $viaEnum);
    }

    #[Test]
    public function getOrdersAppliesEveryFilter(): void
    {
        $this->transport->pushPage([], page: 3, totalPages: 3);

        $query = (new OrderQuery())
            ->page(3)
            ->pageSize(11)
            ->minOrderDate(new DateTimeImmutable('2020-01-01T00:00:00+00:00'))
            ->maxOrderDate(new DateTimeImmutable('2020-12-31T00:00:00+00:00'))
            ->shopIds(11, 3, 4, 22, 3, 4)
            ->orderStateIds(1, 2, 3, 4, 4, 5)
            ->tags('test', 'test2', 'test')
            ->minimumOrderId(1)
            ->modifiedAtMin(new DateTimeImmutable('2020-01-01T01:00:00+00:00'))
            ->modifiedAtMax(new DateTimeImmutable('2020-12-31T01:00:00+00:00'))
            ->articleTitleSource(ArticleSource::ARTICLE_TITLE)
            ->excludeTags();

        $this->endpoint->getOrders($query);

        self::assertSame([
            'page' => 3,
            'pageSize' => 11,
            'articleTitleSource' => ArticleSource::ARTICLE_TITLE->value,
            'minOrderDate' => '2020-01-01T00:00:00+00:00',
            'maxOrderDate' => '2020-12-31T00:00:00+00:00',
            // de-duplicated and re-indexed
            'shopId' => [11, 3, 4, 22],
            'orderStateId' => [1, 2, 3, 4, 5],
            'tag' => ['test', 'test2'],
            'minimumBillBeeOrderId' => 1,
            'modifiedAtMin' => '2020-01-01T01:00:00+00:00',
            'modifiedAtMax' => '2020-12-31T01:00:00+00:00',
            'excludeTags' => 'true',
        ], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function allOrdersWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1], ['BillBeeOrderId' => 2]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 3]], page: 2, totalPages: 2);

        $ids = [];

        foreach ($this->endpoint->allOrders() as $order) {
            $ids[] = $order->id;
        }

        self::assertSame([1, 2, 3], $ids);
        self::assertSame(2, $this->transport->requestCount());
    }

    #[Test]
    public function getPatchableFieldsReturnsStrings(): void
    {
        $this->transport->pushEnvelope(['InvoiceNumber', 'PayedAt']);

        $response = $this->endpoint->getPatchableFields();

        self::assertSame('GET', $this->transport->lastRequest()->method);
        self::assertSame('orders/PatchableFields', $this->transport->lastRequest()->path);
        self::assertSame(['InvoiceNumber', 'PayedAt'], $response->all());
    }

    #[Test]
    public function getOrder(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 3421]);

        $response = $this->endpoint->getOrder(3421);

        self::assertSame('GET', $this->transport->lastRequest()->method);
        self::assertSame('orders/3421', $this->transport->lastRequest()->path);
        self::assertInstanceOf(Order::class, $response->data);
        self::assertSame(3421, $response->data->id);
    }

    #[Test]
    public function getOrderByOrderNumberEncodesTheReference(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 1]);

        $this->endpoint->getOrderByOrderNumber('foo/221 x');

        self::assertSame('orders/findbyextref/foo%2F221%20x', $this->transport->lastRequest()->path);
    }

    #[Test]
    public function createOrderPassesShopIdAsAQueryParam(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 1]);

        $this->endpoint->createOrder(new Order(), 521);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders', $request->path);
        self::assertSame(['shopId' => 521], $request->query);
        self::assertNotNull($request->body);
    }

    #[Test]
    public function addOrderTags(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->addOrderTags(521, ['test', 'test2']);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/521/tags', $request->path);
        self::assertSame(['Tags' => ['test', 'test2']], json_decode((string) $request->body, true));
    }

    #[Test]
    public function addOrderShipment(): void
    {
        $this->transport->pushEnvelope(null);

        self::assertTrue($this->endpoint->addOrderShipment(521, new Shipment()));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/521/shipment', $request->path);
    }

    #[Test]
    public function addOrderShipmentSurfacesApiErrors(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 3, errorMessage: 'nope');

        $this->expectException(ApiException::class);

        $this->endpoint->addOrderShipment(521, new Shipment());
    }

    #[Test]
    public function createDeliveryNoteDefaultsToNoPdf(): void
    {
        $this->transport->pushEnvelope(['OrderNumber' => '1']);

        $this->endpoint->createDeliveryNote(521);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/CreateDeliveryNote/521', $request->path);
        self::assertSame(['includePdf' => 'False'], $request->query);
    }

    #[Test]
    public function createDeliveryNoteWithPdf(): void
    {
        $this->transport->pushEnvelope(['OrderNumber' => '1']);

        $this->endpoint->createDeliveryNote(521, true);

        self::assertSame(['includePdf' => 'True'], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function createInvoiceDefaults(): void
    {
        $this->transport->pushEnvelope(['OrderNumber' => '1']);

        $this->endpoint->createInvoice(521);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/CreateInvoice/521', $request->path);
        self::assertSame(['includeInvoicePdf' => 'False'], $request->query);
    }

    #[Test]
    public function createInvoiceWithEveryOption(): void
    {
        $this->transport->pushEnvelope(['OrderNumber' => '1']);

        $this->endpoint->createInvoice(521, true, 234, 543);

        self::assertSame([
            'includeInvoicePdf' => 'True',
            'templateId' => 234,
            'sendToCloudId' => 543,
        ], $this->transport->lastRequest()->query);
    }

    #[Test]
    public function sendMessageRejectsAMissingSubject(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->sendMessage(521, new MessageForCustomer(
            sendMode: SendMode::EMAIL,
            subject: [],
            body: [new TranslatableText('de', 'test2')],
            alternativeEmailAddress: 'foo@bar.tld',
        ));
    }

    #[Test]
    public function sendMessageRejectsAMissingBody(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->sendMessage(521, new MessageForCustomer(
            sendMode: SendMode::EMAIL,
            subject: [new TranslatableText('de', 'test')],
            body: [],
            alternativeEmailAddress: 'foo@bar.tld',
        ));
    }

    #[Test]
    public function sendMessageRequiresAnAlternativeAddressForExternalEmail(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->sendMessage(521, new MessageForCustomer(
            sendMode: SendMode::EXTERNAL_EMAIL,
            subject: [new TranslatableText('de', 'test')],
            body: [new TranslatableText('de', 'test2')],
            alternativeEmailAddress: '',
        ));
    }

    #[Test]
    public function sendMessage(): void
    {
        $this->transport->pushEnvelope(null);

        $result = $this->endpoint->sendMessage(521, new MessageForCustomer(
            sendMode: SendMode::EXTERNAL_EMAIL,
            subject: [new TranslatableText('de', 'test')],
            body: [new TranslatableText('de', 'test2')],
            alternativeEmailAddress: 'foo@bar.tld',
        ));

        self::assertTrue($result);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/521/send-message', $request->path);
    }

    #[Test]
    public function setOrderTags(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->setOrderTags(521, ['test', 'test2']);

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('orders/521/tags', $request->path);
        self::assertSame(['Tags' => ['test', 'test2']], json_decode((string) $request->body, true));
    }

    #[Test]
    public function setOrderState(): void
    {
        $this->transport->pushEnvelope(null);

        self::assertTrue($this->endpoint->setOrderState(521, 23));

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('orders/521/orderstate', $request->path);
        self::assertSame(['NewStateId' => 23], json_decode((string) $request->body, true));
    }

    #[Test]
    public function patchOrder(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 521]);

        $this->endpoint->patchOrder(521, ['InvoiceNumber' => 4]);

        $request = $this->transport->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('orders/521', $request->path);
        self::assertSame(['InvoiceNumber' => 4], json_decode((string) $request->body, true));
    }
}
