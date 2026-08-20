<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Webhook;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Webhook\WebhookEvent;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookEvent::class)]
final class WebhookEventTest extends TestCase
{
    #[Test]
    public function itExposesItsFieldsAsReadonlyProperties(): void
    {
        $createdAt = new DateTimeImmutable('2026-08-20T10:30:00+00:00');

        $event = new WebhookEvent(
            id: 'evt_1',
            type: 'order.created',
            createdAt: $createdAt,
            payload: ['Foo' => 'bar'],
            shopId: 7,
            orderId: 12,
        );

        self::assertSame('evt_1', $event->id);
        self::assertSame('order.created', $event->type);
        self::assertSame($createdAt, $event->createdAt);
        self::assertSame(['Foo' => 'bar'], $event->payload);
        self::assertSame(7, $event->shopId);
        self::assertSame(12, $event->orderId);
    }

    #[Test]
    #[DataProvider('casingProvider')]
    public function itReadsFieldsRegardlessOfKeyCasing(string $idKey, string $typeKey, string $dateKey): void
    {
        $event = WebhookEvent::fromArray([
            $idKey => 'evt_9',
            $typeKey => 'order.shipped',
            $dateKey => '2026-08-20T10:30:00+00:00',
        ]);

        self::assertSame('evt_9', $event->id);
        self::assertSame('order.shipped', $event->type);
        self::assertSame('2026-08-20T10:30:00+00:00', $event->createdAt->format(DATE_ATOM));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function casingProvider(): iterable
    {
        yield 'pascal case' => ['Id', 'Type', 'CreatedAt'];
        yield 'camel case' => ['id', 'type', 'createdAt'];
        yield 'upper case' => ['ID', 'TYPE', 'CREATEDAT'];
        yield 'aliases' => ['EventId', 'EventType', 'Timestamp'];
    }

    #[Test]
    public function itAcceptsANumericId(): void
    {
        $event = WebhookEvent::fromArray([
            'Id' => 12345,
            'Type' => 'order.created',
            'CreatedAt' => '2026-08-20T10:30:00+00:00',
        ]);

        self::assertSame('12345', $event->id);
    }

    #[Test]
    public function itAcceptsAUnixTimestamp(): void
    {
        $event = WebhookEvent::fromArray([
            'Id' => 'e',
            'Type' => 't',
            'CreatedAt' => 1_766_000_000,
        ]);

        self::assertSame(1_766_000_000, $event->createdAt->getTimestamp());
    }

    #[Test]
    public function itKeepsTheWholeEnvelopeAsPayload(): void
    {
        $data = [
            'Id' => 'e',
            'Type' => 't',
            'CreatedAt' => '2026-08-20T10:30:00+00:00',
            'Custom' => ['nested' => true],
        ];

        self::assertSame($data, WebhookEvent::fromArray($data)->payload);
    }

    #[Test]
    #[DataProvider('optionalIdProvider')]
    public function itReadsOptionalIdsLeniently(mixed $shopId, ?int $expected): void
    {
        $event = WebhookEvent::fromArray([
            'Id' => 'e',
            'Type' => 't',
            'CreatedAt' => '2026-08-20T10:30:00+00:00',
            'ShopId' => $shopId,
        ]);

        self::assertSame($expected, $event->shopId);
    }

    /** @return iterable<string, array{mixed, int|null}> */
    public static function optionalIdProvider(): iterable
    {
        yield 'int' => [42, 42];
        yield 'numeric string' => ['42', 42];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
        yield 'non numeric' => ['abc', null];
        yield 'bool' => [true, null];
    }

    #[Test]
    public function itThrowsOnAMissingField(): void
    {
        $this->expectException(SerializationException::class);
        $this->expectExceptionMessage('"id"');

        WebhookEvent::fromArray(['Type' => 't', 'CreatedAt' => '2026-08-20T10:30:00+00:00']);
    }

    #[Test]
    public function itThrowsOnAnUnparseableDate(): void
    {
        $this->expectException(SerializationException::class);
        $this->expectExceptionMessage('unparseable');

        WebhookEvent::fromArray(['Id' => 'e', 'Type' => 't', 'CreatedAt' => 'yesterday-ish??']);
    }
}
