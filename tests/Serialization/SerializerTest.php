<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Contract\SerializerInterface;
use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Model\Customer;
use BillbeeDe\BillbeeAPI\Model\Invoice;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SerializerTest extends TestCase
{
    private function serializer(): SerializerInterface
    {
        return SerializerFactory::pretty();
    }

    private static function fixture(string $name): string
    {
        $path = __DIR__ . '/../fixtures/' . $name;
        $contents = file_get_contents($path);

        self::assertNotFalse($contents, 'Missing fixture ' . $path);

        return trim($contents);
    }

    /**
     * The models most likely to lose data on a round trip.
     *
     * @return iterable<string, array{0: string, 1: class-string}>
     */
    public static function bigModels(): iterable
    {
        yield 'Order' => ['Model/order.json', Order::class];
        yield 'Product (complete)' => ['Model/complete_product.json', Product::class];
        yield 'Product (minimal)' => ['Model/minimal_product.json', Product::class];
        yield 'Customer' => ['Model/customer.json', Customer::class];
        yield 'Invoice' => ['Model/invoice.json', Invoice::class];
    }

    /** @param class-string $type */
    #[Test]
    #[DataProvider('bigModels')]
    public function itRoundTripsBigModelsWithoutDrift(string $fixture, string $type): void
    {
        $serializer = $this->serializer();
        $json = self::fixture($fixture);

        $first = $serializer->deserialize($json, $type);
        $reEncoded = $serializer->serialize($first);
        $second = $serializer->deserialize($reEncoded, $type);

        self::assertEquals($first, $second, 'Object drifted across a round trip.');
        self::assertJsonStringEqualsJsonString($reEncoded, $serializer->serialize($second));
    }

    /** @param class-string $type */
    #[Test]
    #[DataProvider('bigModels')]
    public function serializingMatchesTheOriginalWirePayload(string $fixture, string $type): void
    {
        $serializer = $this->serializer();
        $json = self::fixture($fixture);

        self::assertJsonStringEqualsJsonString(
            $json,
            $serializer->serialize($serializer->deserialize($json, $type)),
        );
    }

    #[Test]
    public function itDeserializesAList(): void
    {
        $orders = $this->serializer()->deserializeList(
            '[{"BillBeeOrderId": 1}, {"BillBeeOrderId": 2}]',
            Order::class,
        );

        self::assertCount(2, $orders);
        self::assertSame([1, 2], array_map(static fn (Order $o): ?int => $o->id, $orders));
    }

    #[Test]
    public function anEmptyListDeserializesToAnEmptyArray(): void
    {
        self::assertSame([], $this->serializer()->deserializeList('[]', Order::class));
    }

    #[Test]
    public function deserializeListRejectsANonArrayPayload(): void
    {
        $this->expectException(SerializationException::class);

        $this->serializer()->deserializeList('{"BillBeeOrderId": 1}', Order::class);
    }

    #[Test]
    public function toArrayProducesWireKeys(): void
    {
        $array = $this->serializer()->toArray(new Product(id: 7, sku: 'ABC', ean: '123'));

        self::assertSame(7, $array['Id']);
        self::assertSame('ABC', $array['SKU']);
        self::assertSame('123', $array['EAN']);
        self::assertArrayNotHasKey('sku', $array);
    }

    #[Test]
    public function invalidJsonThrows(): void
    {
        $this->expectException(SerializationException::class);

        $this->serializer()->deserialize('{not json', Order::class);
    }

    #[Test]
    public function theInvalidJsonExceptionCarriesTheBody(): void
    {
        try {
            $this->serializer()->deserialize('{not json', Order::class);
            self::fail('Expected a SerializationException.');
        } catch (SerializationException $e) {
            self::assertSame('{not json', $e->responseBody);
        }
    }

    #[Test]
    public function unknownWireKeysAreIgnored(): void
    {
        $order = $this->serializer()->deserialize(
            '{"BillBeeOrderId": 1, "SomeFieldBillbeeAddedLater": "surprise"}',
            Order::class,
        );

        self::assertSame(1, $order->id);
    }

    #[Test]
    public function nullValuesAreOmittedFromOutput(): void
    {
        $json = $this->serializer()->serialize(new Order(id: 1));

        self::assertStringNotContainsString('null', $json);
    }

    #[Test]
    public function theFactoryReusesASingleInstance(): void
    {
        self::assertSame(SerializerFactory::default(), SerializerFactory::default());
        self::assertSame(SerializerFactory::pretty(), SerializerFactory::pretty());
    }

    #[Test]
    public function theDefaultSerializerEmitsCompactJson(): void
    {
        $json = SerializerFactory::default()->serialize(new Order(id: 1));

        self::assertStringNotContainsString("\n", $json);
    }

    #[Test]
    public function anIntegerIsAcceptedForAStringField(): void
    {
        // Billbee sends Order.Id as an int on some endpoints and a string on
        // others. JMS coerced this silently; refusing it would be a regression.
        $order = $this->serializer()->deserialize('{"Id": 100000187723587}', Order::class);

        self::assertSame('100000187723587', $order->externalId);
    }

    #[Test]
    public function aNumericStringIsAcceptedForANumericField(): void
    {
        $product = $this->serializer()->deserialize('{"Id": "7", "Price": "10.5"}', Product::class);

        self::assertSame(7, $product->id);
        self::assertSame(10.5, $product->price);
    }

    #[Test]
    public function anIntegerIsWidenedForAFloatField(): void
    {
        $product = $this->serializer()->deserialize('{"Id": 1, "Price": 10}', Product::class);

        self::assertSame(10.0, $product->price);
    }

    #[Test]
    public function zeroFractionsArePreserved(): void
    {
        $json = SerializerFactory::default()->serialize(new Product(id: 1, price: 10.0));

        self::assertStringContainsString('"Price":10.0', $json);
    }
}
