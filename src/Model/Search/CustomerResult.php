<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model\Search;

final readonly class CustomerResult
{
    public function __construct(
        public int $id = 0,

        public string $name = '',

        public string $addresses = '',

        public string $number = '',
    ) {
    }
}
