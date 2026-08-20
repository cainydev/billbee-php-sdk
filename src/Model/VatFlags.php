<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class VatFlags
{
    public function __construct(
        public bool $thirdPartyCountry = false,

        public bool $srcCountryIsEqualToDstCountry = false,

        public bool $customerHasVatId = false,

        public bool $euDeliveryThresholdExceeded = false,

        public bool $ossEnabled = false,

        public bool $sellerIsRegisteredInDstCountry = false,

        public bool $orderDistributionCountryIsEmpty = false,

        public bool $userProfileCountryIsEmpty = false,

        public bool $setIglWhenVatIdIsAvailableEnabled = false,

        public string $ratesFrom = "",

        public string $vatIdFrom = "",

        public bool $isDistanceSale = false,
    ) {
    }
}
