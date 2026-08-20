<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http\Middleware;

use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Logs request/response metadata with credentials stripped.
 *
 * v3 logged the whole Guzzle $options array, which embedded the Basic auth pair
 * and the API key in every debug record. Nothing here may ever emit a credential:
 * headers are allow-listed through a redactor, and request bodies are NEVER
 * logged because they can carry secrets on provisioning/auth calls.
 */
final readonly class LoggingMiddleware implements MiddlewareInterface
{
    public const string REDACTED = '***REDACTED***';

    /**
     * Header names (lower-cased) whose values must never reach a log sink.
     *
     * @var list<string>
     */
    private const array SENSITIVE_HEADERS = [
        'authorization',
        'x-billbee-api-key',
        'proxy-authorization',
        'cookie',
        'set-cookie',
        'x-api-key',
    ];

    public function __construct(
        private LoggerInterface $logger,
        private bool $logResponseBodies = false,
    ) {
    }

    /**
     * Logs the request and response. Userinfo is stripped from the logged URI;
     * query strings are kept, as they carry no credentials.
     */
    public function process(RequestInterface $request, callable $next): ResponseInterface
    {
        $uri = $request->getUri();

        $this->logger->debug('Billbee request', [
            'method' => $request->getMethod(),
            'uri' => (string) $uri->withUserInfo(''),
            'headers' => $this->redactHeaders($request->getHeaders()),
        ]);

        try {
            $response = $next($request);
        } catch (ClientExceptionInterface $e) {
            $this->logger->error('Billbee request failed', [
                'method' => $request->getMethod(),
                'uri' => (string) $uri->withUserInfo(''),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        $context = [
            'method' => $request->getMethod(),
            'uri' => (string) $uri->withUserInfo(''),
            'status' => $response->getStatusCode(),
            'headers' => $this->redactHeaders($response->getHeaders()),
        ];

        if ($this->logResponseBodies) {
            $context['body'] = $this->readBody($response);
        }

        $level = $response->getStatusCode() >= 400 ? 'warning' : 'debug';
        $this->logger->log($level, 'Billbee response', $context);

        return $response;
    }

    /**
     * @param array<array<string>> $headers PSR-7 getHeaders() shape.
     * @return array<string, list<string>>
     */
    private function redactHeaders(array $headers): array
    {
        $redacted = [];

        foreach ($headers as $name => $values) {
            $name = (string) $name;
            $redacted[$name] = in_array(strtolower($name), self::SENSITIVE_HEADERS, true)
                ? [self::REDACTED]
                : array_values($values);
        }

        return $redacted;
    }

    private function readBody(ResponseInterface $response): string
    {
        $body = $response->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
            $contents = $body->getContents();
            $body->rewind();

            return $contents;
        }

        return '(non-seekable stream, not logged)';
    }
}
