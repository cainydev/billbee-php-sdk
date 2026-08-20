<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;

/**
 * Turns a single-object `BillbeeResponse` back into the bare model.
 *
 * v4 endpoints hand callers the model, not the envelope, so every single-read
 * needs the same unwrap. A `Data: null` body is a 200-shaped miss and surfaces
 * as the NotFoundException callers already handle, rather than as a null that
 * would violate the declared return type.
 *
 * @internal
 */
trait UnwrapsModels
{
    /**
     * @template TModel of object
     * @param BillbeeResponse<TModel> $response
     * @param string $what The noun used in the failure message, e.g. "order".
     * @param int|string|null $ref The identifier that was looked up, if any.
     * @return TModel
     */
    final protected static function unwrap(
        BillbeeResponse $response,
        string $what,
        int|string|null $ref = null,
    ): object {
        $data = $response->data;

        if (is_object($data)) {
            return $data;
        }

        throw new NotFoundException(
            $ref === null
                ? sprintf('The Billbee API returned no %s where one was expected.', $what)
                : sprintf('No %s found for "%s".', $what, $ref),
        );
    }
}
