<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Exception;

use Throwable;

final class TransportException extends BillbeeException
{
    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?string $requestId = null,
        ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $requestId, $responseBody, $previous);
    }
}
