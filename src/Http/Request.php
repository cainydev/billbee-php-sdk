<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

/**
 * Internal, transport-agnostic description of a request.
 *
 * Deliberately NOT a PSR-7 message: it is built long before a PSR-17 factory is
 * available and carries the un-encoded query array so the transport owns encoding.
 */
final readonly class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public ?string $body = null,
        public array $headers = [],
    ) {
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = $this->headers;
        $headers[$name] = $value;

        return new self($this->method, $this->path, $this->query, $this->body, $headers);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function withQuery(array $query): self
    {
        return new self($this->method, $this->path, $query, $this->body, $this->headers);
    }
}
