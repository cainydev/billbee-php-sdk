<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\OrdersEndpoint;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\DeliveryNoteDocument;
use BillbeeDe\BillbeeAPI\Model\InvoiceDocument;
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
    public function pageUsesTheDefaultQuery(): void
    {
        $this->transport->pushPage([], page: 1, totalPages: 1);

        $this->endpoint->page();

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
        $this->endpoint->where((new OrderQuery())->orderStates(OrderState::PAID, OrderState::SHIPPED))->page();
        $viaEnum = $this->transport->lastRequest()->query;

        $this->transport->pushPage([], page: 1, totalPages: 1);
        $this->endpoint->where((new OrderQuery())->orderStateIds(3, 4))->page();
        $viaInt = $this->transport->lastRequest()->query;

        self::assertSame([3, 4], $viaEnum['orderStateId']);
        self::assertSame($viaInt, $viaEnum);
    }

    #[Test]
    public function whereAppliesEveryFilter(): void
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

        $this->endpoint->where($query)->page();

        self::assertSame([
            'page' => 3,
            'pageSize' => 11,
            'articleTitleSource' => ArticleSource::ARTICLE_TITLE->value,
            'minOrderDate' => '2020-01-01T00:00:00+00:00',
            'maxOrderDate' => '2020-12-31T00:00:00+00:00',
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
    public function iteratingWalksEveryPage(): void
    {
        $this->transport
            ->pushPage([['BillBeeOrderId' => 1], ['BillBeeOrderId' => 2]], page: 1, totalPages: 2)
            ->pushPage([['BillBeeOrderId' => 3]], page: 2, totalPages: 2);

        $ids = [];

        foreach ($this->endpoint as $order) {
            $ids[] = $order->id;
        }

        self::assertSame([1, 2, 3], $ids);
        self::assertSame(2, $this->transport->requestCount());
    }

    #[Test]
    public function patchableFieldsReturnsStrings(): void
    {
        $this->transport->pushEnvelope(['InvoiceNumber', 'PayedAt']);

        $fields = $this->endpoint->patchableFields();

        self::assertSame('GET', $this->transport->lastRequest()->method);
        self::assertSame('orders/PatchableFields', $this->transport->lastRequest()->path);
        self::assertSame(['InvoiceNumber', 'PayedAt'], $fields);
    }

    #[Test]
    public function findReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 3421]);

        $order = $this->endpoint->find(3421);

        self::assertSame('GET', $this->transport->lastRequest()->method);
        self::assertSame('orders/3421', $this->transport->lastRequest()->path);
        self::assertInstanceOf(Order::class, $order);
        self::assertSame(3421, $order->id);
    }

    #[Test]
    public function findThrowsOnA404(): void
    {
        $this->transport->pushNotFound();

        $this->expectException(NotFoundException::class);

        $this->endpoint->find(1);
    }

    #[Test]
    public function findOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findOrNull(1));
        self::assertSame('orders/1', $this->transport->lastRequest()->path);
    }

    #[Test]
    public function findOrNullStillReturnsTheModelOnAHit(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 9]);

        $order = $this->endpoint->findOrNull(9);

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(9, $order->id);
    }

    #[Test]
    public function findOrNullDoesNotSwallowOtherErrors(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 7, errorMessage: 'boom');

        $this->expectException(ApiException::class);

        $this->endpoint->findOrNull(1);
    }

    #[Test]
    public function findTreatsAnEmptyPayloadAsAMiss(): void
    {
        $this->transport->pushEnvelope(null);

        $this->expectException(NotFoundException::class);

        $this->endpoint->find(1);
    }

    #[Test]
    public function findByNumberEncodesTheReference(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 1]);

        $order = $this->endpoint->findByNumber('foo/221 x');

        self::assertSame('orders/findbyextref/foo%2F221%20x', $this->transport->lastRequest()->path);
        self::assertSame(1, $order->id);
    }

    #[Test]
    public function findByNumberOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findByNumberOrNull('nope'));
    }

    #[Test]
    public function createPassesShopIdAsAQueryParamAndReturnsTheModel(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 1]);

        $order = $this->endpoint->create(new Order(), 521);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders', $request->path);
        self::assertSame(['shopId' => 521], $request->query);
        self::assertNotNull($request->body);
        self::assertSame(1, $order->id);
    }

    #[Test]
    public function addTagsTakesVariadicsAndReturnsNothing(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->addTags(521, 'test', 'test2');

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/521/tags', $request->path);
        self::assertSame(['Tags' => ['test', 'test2']], json_decode((string) $request->body, true));
    }

    #[Test]
    public function addShipment(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->addShipment(521, new Shipment());

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/521/shipment', $request->path);
    }

    #[Test]
    public function addShipmentSurfacesApiErrors(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 3, errorMessage: 'nope');

        $this->expectException(ApiException::class);

        $this->endpoint->addShipment(521, new Shipment());
    }

    #[Test]
    public function createDeliveryNoteDefaultsToNoPdf(): void
    {
        $this->transport->pushEnvelope(['OrderNumber' => '1']);

        $document = $this->endpoint->createDeliveryNote(521);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/CreateDeliveryNote/521', $request->path);
        self::assertSame(['includePdf' => 'False'], $request->query);
        self::assertInstanceOf(DeliveryNoteDocument::class, $document);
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

        $document = $this->endpoint->createInvoice(521);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/CreateInvoice/521', $request->path);
        self::assertSame(['includeInvoicePdf' => 'False'], $request->query);
        self::assertInstanceOf(InvoiceDocument::class, $document);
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

        $this->endpoint->sendMessage(521, new MessageForCustomer(
            sendMode: SendMode::EXTERNAL_EMAIL,
            subject: [new TranslatableText('de', 'test')],
            body: [new TranslatableText('de', 'test2')],
            alternativeEmailAddress: 'foo@bar.tld',
        ));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('orders/521/send-message', $request->path);
    }

    #[Test]
    public function setTags(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->setTags(521, 'test', 'test2');

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('orders/521/tags', $request->path);
        self::assertSame(['Tags' => ['test', 'test2']], json_decode((string) $request->body, true));
    }

    #[Test]
    public function setTagsWithNoTagsClearsThem(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->setTags(521);

        self::assertSame(['Tags' => []], json_decode((string) $this->transport->lastRequest()->body, true));
    }

    #[Test]
    public function setStateTakesTheEnum(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->setState(521, OrderState::SHIPPED);

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('orders/521/orderstate', $request->path);
        self::assertSame(
            ['NewStateId' => OrderState::SHIPPED->value],
            json_decode((string) $request->body, true),
        );
    }

    #[Test]
    public function patchReturnsTheUpdatedModel(): void
    {
        $this->transport->pushEnvelope(['BillBeeOrderId' => 521]);

        $order = $this->endpoint->patch(521, ['InvoiceNumber' => 4]);

        $request = $this->transport->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('orders/521', $request->path);
        self::assertSame(['InvoiceNumber' => 4], json_decode((string) $request->body, true));
        self::assertSame(521, $order->id);
    }
}
