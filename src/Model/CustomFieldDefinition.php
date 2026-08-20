<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Type\CustomFieldDefinitionType;

/**
 * Represents a custom field definition in the Billbee API
 */
final class CustomFieldDefinition
{
    public function __construct(
        public ?int $id = null,

        public ?string $name = null,

        /** @var array<string, mixed>|null */
        public ?array $configuration = null,

        public ?CustomFieldDefinitionType $type = null,

        public bool $isNullable = false,
    ) {
    }
}
