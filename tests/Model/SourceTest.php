<?php

namespace BillbeeDe\Tests\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Model\Source;
use BillbeeDe\BillbeeAPI\Type\Partner;
use BillbeeDe\Tests\BillbeeAPI\SerializerTestCase;
use PHPUnit\Framework\Attributes\Test;

class SourceTest extends SerializerTestCase
{
    public static function getFixturePath(): string
    {
        return 'Model/source.json';
    }

    public static function getExpectedObject(): Source
    {
        return new Source(
            id: 36174052,
            source: "manual",
            sourceId: "test",
            apiAccountName: "test",
            apiAccountId: 70815,
            exportFactor: 1.0,
            stockSyncInactive: false,
            stockSyncMin: 2.0,
            stockSyncMax: 3.0,
            unitsPerItem: 1.0,
            custom: null,
        );
    }

    #[Test]
    public function itMapsAKnownSourceToItsPartnerCase(): void
    {
        self::assertSame(Partner::MANUAL, (new Source(source: 'manual'))->partner());
    }

    #[Test]
    public function itReturnsNullForASourceOutsideTheEnum(): void
    {
        $source = new Source(source: 'a-shop-added-after-this-release');

        self::assertNull($source->partner());
        self::assertSame('a-shop-added-after-this-release', $source->source);
    }

    #[Test]
    public function itReturnsNullWhenNoSourceIsSet(): void
    {
        self::assertNull((new Source())->partner());
    }

    #[Test]
    public function itDeserializesAnUnknownSourceInsteadOfThrowing(): void
    {
        $json = '{"Id":1,"Source":"a-shop-added-after-this-release"}';

        $source = self::serializer()->deserialize($json, Source::class);

        self::assertInstanceOf(Source::class, $source);
        self::assertSame('a-shop-added-after-this-release', $source->source);
        self::assertNull($source->partner());
        self::assertJsonStringEqualsJsonString(
            $json,
            self::serializer()->serialize(new Source(id: 1, source: 'a-shop-added-after-this-release')),
        );
    }
}
