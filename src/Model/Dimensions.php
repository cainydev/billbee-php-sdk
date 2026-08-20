<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;

final class Dimensions
{
    public function __construct(
        #[BillbeeProperty('width')]
        public float $width = 0.0,

        #[BillbeeProperty('height')]
        public float $height = 0.0,

        #[BillbeeProperty('length')]
        public float $length = 0.0,
    ) {
    }
}
