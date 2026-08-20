<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Exception;

use RuntimeException;
use Throwable;

abstract class BillbeeException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?string $requestId = null,
        public readonly ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
