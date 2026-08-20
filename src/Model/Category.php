<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

/**
 * Represents a category in the Billbee API
 */
final class Category
{
    public function __construct(
        public ?int $id = null,

        public ?string $name = '',
    ) {
    }
}
