<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class OrderItemAttribute
{
    public function __construct(
        public string $id,

        public string $name,

        public string $value,

        public float $price,
    ) {
    }
}
