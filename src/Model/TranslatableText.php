<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class TranslatableText
{
    public function __construct(
        public ?string $text = null,

        public ?string $languageCode = null,
    ) {
    }
}
