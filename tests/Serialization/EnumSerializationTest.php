<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Type\OrderState;
use BillbeeDe\BillbeeAPI\Type\ProductType;
use BillbeeDe\BillbeeAPI\Type\VatMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnumSerializationTest extends TestCase
{
    /**
     * @return iterable<string, array{0: int, 1: OrderState}>
     */
    public static function knownOrderStates(): iterable
    {
        yield 'ordered' => [1, OrderState::ORDERED];
        yield 'shipped' => [4, OrderState::SHIPPED];
        yield 'archived' => [9, OrderState::ARCHIVED];
        yield 'packed' => [13, OrderState::PACKED];
    }

    #[Test]
    #[DataProvider('knownOrderStates')]
    public function itMapsBackedEnumsByValue(int $wire, OrderState $expected): void
    {
        $order = SerializerFactory::pretty()->deserialize(
            sprintf('{"BillBeeOrderId": 1, "State": %d}', $wire),
            Order::class,
        );

        self::assertSame($expected, $order->state);
    }

    #[Test]
    public function itSerializesEnumsBackToTheirValue(): void
    {
        $json = SerializerFactory::pretty()->serialize(new Order(id: 1, state: OrderState::SHIPPED));

        self::assertStringContainsString('"State": 4', $json);
    }

    #[Test]
    public function anUnknownEnumValueThrows(): void
    {
        $this->expectException(SerializationException::class);

        SerializerFactory::pretty()->deserialize(
            '{"BillBeeOrderId": 1, "State": 9999}',
            Order::class,
        );
    }

    #[Test]
    public function theExceptionNamesTheOffendingValue(): void
    {
        try {
            SerializerFactory::pretty()->deserialize(
                '{"BillBeeOrderId": 1, "State": 4242}',
                Order::class,
            );
            self::fail('Expected a SerializationException.');
        } catch (SerializationException $e) {
            self::assertStringContainsString('4242', $e->getMessage());
            self::assertStringContainsString(OrderState::class, $e->getMessage());
        }
    }

    #[Test]
    public function itDoesNotSilentlyFallBackToTheDefaultCase(): void
    {
        // An unmapped value must throw rather than fall back to a default case,
        // which would hide real API drift.
        $thrown = false;

        try {
            SerializerFactory::pretty()->deserialize(
                '{"BillBeeOrderId": 1, "State": 10}',
                Order::class,
            );
        } catch (SerializationException) {
            $thrown = true;
        }

        self::assertTrue($thrown, 'Unknown enum value must throw, not fall back to a default.');
    }

    #[Test]
    public function anUnknownVatModeThrows(): void
    {
        $this->expectException(SerializationException::class);

        SerializerFactory::pretty()->deserialize(
            '{"BillBeeOrderId": 1, "VatMode": 77}',
            Order::class,
        );
    }

    #[Test]
    public function anUnknownProductTypeThrows(): void
    {
        $this->expectException(SerializationException::class);

        SerializerFactory::pretty()->deserialize('{"Id": 1, "Type": 88}', Product::class);
    }

    #[Test]
    public function aNumericStringIsCoercedForIntBackedEnums(): void
    {
        $order = SerializerFactory::pretty()->deserialize(
            '{"BillBeeOrderId": 1, "State": "4"}',
            Order::class,
        );

        self::assertSame(OrderState::SHIPPED, $order->state);
    }

    #[Test]
    public function aKnownVatModeStillRoundTrips(): void
    {
        $serializer = SerializerFactory::pretty();
        $order = new Order(id: 1, vatMode: VatMode::INTRA_COMMUNITY_DELIVERY);

        $back = $serializer->deserialize($serializer->serialize($order), Order::class);

        self::assertSame(VatMode::INTRA_COMMUNITY_DELIVERY, $back->vatMode);
    }

    #[Test]
    public function aProductTypeRoundTrips(): void
    {
        $serializer = SerializerFactory::pretty();
        $product = new Product(id: 1, type: ProductType::BUNDLE);

        $back = $serializer->deserialize($serializer->serialize($product), Product::class);

        self::assertSame(ProductType::BUNDLE, $back->type);
    }
}
