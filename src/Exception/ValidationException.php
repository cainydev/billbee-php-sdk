<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Exception;

use Throwable;

final class ValidationException extends BillbeeException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        ?int $statusCode = null,
        ?string $requestId = null,
        ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $requestId, $responseBody, $previous);
    }
}
