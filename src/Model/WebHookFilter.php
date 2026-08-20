<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class WebHookFilter
{
    public function __construct(
        public ?string $name = null,

        public ?string $description = null,
    ) {
    }
}
