<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\Partner;

final class OrderUser
{
    public function __construct(
        public ?string $platform = null,

        #[BillbeeProperty('BillbeeShopName')]
        public ?string $shopName = null,

        #[BillbeeProperty('BillbeeShopId')]
        public ?int $shopId = null,

        public ?string $id = null,

        public ?string $nick = null,

        public ?string $firstName = null,

        public ?string $lastName = null,

        public ?string $fullName = null,

        public ?string $email = null,
    ) {
    }

    /**
     * The platform as a {@see Partner} case, or null when Billbee reports a
     * platform this SDK release does not know. The raw value stays in
     * {@see self::$platform}.
     */
    public function partner(): ?Partner
    {
        return $this->platform === null ? null : Partner::tryFrom($this->platform);
    }
}
