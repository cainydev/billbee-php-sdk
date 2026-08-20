<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Model\Address;
use BillbeeDe\BillbeeAPI\Model\Dimensions;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Model\ShippingProvider;
use BillbeeDe\BillbeeAPI\Model\SoldProduct;
use BillbeeDe\BillbeeAPI\Serialization\BillbeeNameConverter;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BillbeeNameConverterTest extends TestCase
{
    /**
     * Every irregular wire name, pinned. These are the ones a refactor would
     * silently break, so they are asserted by hand rather than derived.
     *
     * @return iterable<string, array{0: class-string, 1: string, 2: string}>
     */
    public static function irregularNames(): iterable
    {
        yield 'Product::sku' => [Product::class, 'sku', 'SKU'];
        yield 'Product::ean' => [Product::class, 'ean', 'EAN'];
        yield 'Product::attributes' => [Product::class, 'attributes', 'BasicAttributes'];
        yield 'Product::vatRateNormal' => [Product::class, 'vatRateNormal', 'Vat1Rate'];
        yield 'Product::vatRateReduced' => [Product::class, 'vatRateReduced', 'Vat2Rate'];
        yield 'Order::id' => [Order::class, 'id', 'BillBeeOrderId'];
        yield 'Order::parentOrderId' => [Order::class, 'parentOrderId', 'BillBeeParentOrderId'];
        yield 'Order::externalId' => [Order::class, 'externalId', 'Id'];
        yield 'Order::isCancellationFor' => [Order::class, 'isCancellationFor', 'IsCancelationFor'];
        yield 'Order::shipments' => [Order::class, 'shipments', 'ShippingIds'];
        yield 'Order::historyEntries' => [Order::class, 'historyEntries', 'History'];
        yield 'Address::id' => [Address::class, 'id', 'BillbeeId'];
        yield 'SoldProduct::taric' => [SoldProduct::class, 'taric', 'TARICCode'];
        yield 'Dimensions::width lowercase' => [Dimensions::class, 'width', 'width'];
        yield 'ShippingProvider::id lowercase' => [ShippingProvider::class, 'id', 'id'];
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('irregularNames')]
    public function itMapsIrregularNamesInBothDirections(string $class, string $property, string $wire): void
    {
        $converter = new BillbeeNameConverter();

        self::assertSame($wire, $converter->normalize($property, $class, 'json'));
        self::assertSame($property, $converter->denormalize($wire, $class, 'json'));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function regularNames(): iterable
    {
        yield 'id' => ['id', 'Id'];
        yield 'costPrice' => ['costPrice', 'CostPrice'];
        yield 'countryOfOrigin' => ['countryOfOrigin', 'CountryOfOrigin'];
        yield 'stockReduceItemsPerSale' => ['stockReduceItemsPerSale', 'StockReduceItemsPerSale'];
    }

    #[Test]
    #[DataProvider('regularNames')]
    public function itUpperCasesTheFirstLetterByDefault(string $property, string $wire): void
    {
        // Product has no override for any of these, so the default rule applies.
        self::assertSame($wire, (new BillbeeNameConverter())->normalize($property, Product::class, 'json'));
        self::assertSame($wire, BillbeeNameConverter::defaultName($property));
    }

    #[Test]
    public function aLocalOnlyPropertyNeverReachesTheWire(): void
    {
        $json = SerializerFactory::pretty()->serialize(new Address(id: 1, comment: 'internal note'));

        self::assertStringNotContainsString('internal note', $json);
        self::assertStringNotContainsString('Comment', $json);
    }

    #[Test]
    public function aLocalOnlyPropertyIsNotPopulatedFromTheWire(): void
    {
        $address = SerializerFactory::pretty()->deserialize(
            '{"BillbeeId": 1, "Comment": "should be ignored"}',
            Address::class,
        );

        self::assertNull($address->comment);
    }
}
