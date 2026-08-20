<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization\Attribute;

use Attribute;

/**
 * Marks a property as local-only: never read from nor written to the wire.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class BillbeeIgnore
{
}
