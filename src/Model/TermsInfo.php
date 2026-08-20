<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class TermsInfo
{
    public function __construct(
        #[BillbeeProperty('LinkToTermsWebPage')]
        public ?string $termsWebPageLink = null,

        #[BillbeeProperty('LinkToPrivacyWebPage')]
        public ?string $privacyWebPageLink = null,

        #[BillbeeProperty('LinkToTermsHtmlContent')]
        public ?string $termsContentLink = null,

        #[BillbeeProperty('LinkToPrivacyHtmlContent')]
        public ?string $privacyContentLink = null,
    ) {
    }
}
