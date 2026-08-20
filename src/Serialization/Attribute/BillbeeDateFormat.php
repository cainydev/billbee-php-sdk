<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization\Attribute;

use Attribute;

/**
 * Pins the SERIALIZATION format of a date property.
 *
 * Deserialization is always lenient regardless of this attribute — it exists
 * only because a handful of Billbee endpoints echo back a non-DATE_ATOM shape
 * (fractional seconds, no offset) and v3 emitted exactly that. Without it these
 * fields would silently change on the wire.
 *
 * Omit it and the property serializes as DATE_ATOM, which is the default.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class BillbeeDateFormat
{
    public function __construct(
        public string $format,
        public ?string $timezone = null,
    ) {
    }
}
