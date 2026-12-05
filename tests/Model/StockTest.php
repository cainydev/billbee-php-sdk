<?php

namespace BillbeeDe\Tests\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Model\Product;
use BillbeeDe\BillbeeAPI\Model\Stock;
use PHPUnit\Framework\Attributes\Test;
use BillbeeDe\Tests\BillbeeAPI\SerializerTestCase;

class StockTest extends SerializerTestCase
{
    public static function getFixturePath(): string
    {
        return 'Model/stock.json';
    }

    public static function getExpectedObject(): Stock
    {
        return new Stock(
            sku: "foobar",
            reason: "Import",
            oldQuantity: 12.33,
            newQuantity: 19.66,
            deltaQuantity: 7.33,
            autosubtractReservedAmount: true,
        );
    }

    #[Test]
    public function adjustComputesTheNewQuantityFromTheDelta(): void
    {
        $stock = Stock::adjust(new Product(sku: 'foobar', stockCurrent: 10.0), -3.0, 'Sale');

        self::assertSame('foobar', $stock->sku);
        self::assertSame('Sale', $stock->reason);
        self::assertSame(10.0, $stock->oldQuantity);
        self::assertSame(7.0, $stock->newQuantity);
        self::assertSame(-3.0, $stock->deltaQuantity);
    }

    #[Test]
    public function adjustTreatsUnknownStockAsZero(): void
    {
        $stock = Stock::adjust(new Product(sku: 'foobar'), 5.0);

        self::assertSame(0.0, $stock->oldQuantity);
        self::assertSame(5.0, $stock->newQuantity);
    }
}
