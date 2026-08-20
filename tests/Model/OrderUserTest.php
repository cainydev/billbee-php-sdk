<?php

namespace BillbeeDe\Tests\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Model\OrderUser;
use BillbeeDe\BillbeeAPI\Type\Partner;
use BillbeeDe\Tests\BillbeeAPI\SerializerTestCase;
use PHPUnit\Framework\Attributes\Test;

class OrderUserTest extends SerializerTestCase
{
    public static function getFixturePath(): string
    {
        return 'Model/seller.json';
    }

    public static function getExpectedObject(): OrderUser
    {
        return new OrderUser(
            platform: "avocadostore",
            shopName: "test",
            shopId: 100000000092372,
            id: "1234",
            nick: "nick name",
            firstName: "vorname",
            lastName: "nachname",
            fullName: "vorname nachname",
            email: "max@muster.tld",
        );
    }

    #[Test]
    public function itMapsAKnownPlatformToItsPartnerCase(): void
    {
        self::assertSame(Partner::SHOPIFY, (new OrderUser(platform: 'shopify'))->partner());
    }

    /**
     * The recorded fixture carries "avocadostore", which is NOT a Partner case.
     * Typing $platform as Partner would make this real payload throw, which is
     * why the raw string is kept and the enum is offered as an accessor.
     */
    #[Test]
    public function itReturnsNullForThePlatformInTheFixtureBecauseItIsNotAPartnerCase(): void
    {
        $user = self::serializer()->deserialize(self::fixture(), OrderUser::class);

        self::assertInstanceOf(OrderUser::class, $user);
        self::assertSame('avocadostore', $user->platform);
        self::assertNull($user->partner());
        self::assertNotContains('avocadostore', array_column(Partner::cases(), 'value'));
    }

    #[Test]
    public function itReturnsNullWhenNoPlatformIsSet(): void
    {
        self::assertNull((new OrderUser())->partner());
    }
}
