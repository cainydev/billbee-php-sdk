<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Type\LayoutType;

final class Layout
{
    public function __construct(
        public int $id,

        public ?string $name = '',

        public LayoutType $type = LayoutType::INVOICE,
    ) {
    }
}
