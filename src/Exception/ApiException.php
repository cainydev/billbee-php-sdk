<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Exception;

use Throwable;

class ApiException extends BillbeeException
{
    public function __construct(
        string $message,
        public readonly int $errorCode = 0,
        public readonly ?string $errorMessage = null,
        ?int $statusCode = null,
        ?string $requestId = null,
        ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $requestId, $responseBody, $previous);
    }
}
