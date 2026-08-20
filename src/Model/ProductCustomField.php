<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class ProductCustomField
{
    public function __construct(
        public ?int $id,

        public ?int $definitionId,

        public ?CustomFieldDefinition $definition,

        public ?int $articleId,

        public mixed $value,
    ) {
    }
}
