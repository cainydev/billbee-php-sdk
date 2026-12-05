<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use BillbeeDe\BillbeeAPI\Contract\TransportInterface;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Exception\AuthenticationException;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Exception\RateLimitException;
use BillbeeDe\BillbeeAPI\Exception\ServerException;
use BillbeeDe\BillbeeAPI\Exception\TransportException;
use BillbeeDe\BillbeeAPI\Exception\ValidationException;
use BillbeeDe\BillbeeAPI\Http\Middleware\LoggingMiddleware;
use BillbeeDe\BillbeeAPI\Http\Middleware\RateLimitMiddleware;
use BillbeeDe\BillbeeAPI\Http\Middleware\RetryMiddleware;
use BillbeeDe\BillbeeAPI\Http\Middleware\UserAgentMiddleware;
use DateTimeImmutable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * PSR-18 driven transport. Builds a PSR-7 request from the internal Request
 * description, runs it through the middleware stack, and maps HTTP status codes
 * onto the exception hierarchy.
 */
final readonly class Transport implements TransportInterface
{
    /** Response headers consulted, in order, for a correlation id. */
    private const array REQUEST_ID_HEADERS = ['X-Request-Id', 'X-Correlation-Id'];

    private MiddlewareStack $stack;

    public function __construct(
        private Config $config,
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        ?MiddlewareStack $stack = null,
        ?Sleeper $sleeper = null,
        ?Clock $clock = null,
    ) {
        $this->stack = $stack ?? self::defaultStack(
            $config,
            $sleeper ?? new RealSleeper(),
            $clock ?? new SystemClock(),
        );
    }

    /**
     * Default order, outermost first: UserAgent -> Retry -> RateLimit -> Logging.
     *
     * Retry sits outside RateLimit and Logging so that every attempt, retries
     * included, spends a rate-limit token and gets its own log records. Logging
     * is innermost so the logged exchange is the one that went on the wire,
     * without pacing delays mixed in.
     */
    public static function defaultStack(Config $config, Sleeper $sleeper, Clock $clock): MiddlewareStack
    {
        /** @var list<MiddlewareInterface> $middleware */
        $middleware = [
            new UserAgentMiddleware($config->userAgent),
            new RetryMiddleware($config->retryPolicy, $sleeper, $clock),
        ];

        $limiter = $config->rateLimiter ?? (
            $config->requestsPerMinute !== null
                ? TokenBucket::perMinute($config->requestsPerMinute, $clock)
                : null
        );

        if ($limiter !== null) {
            $middleware[] = new RateLimitMiddleware($limiter, $sleeper);
        }

        if ($config->logRequests) {
            $middleware[] = new LoggingMiddleware($config->logger, $config->logResponseBodies);
        }

        return MiddlewareStack::fromArray($middleware);
    }

    public function send(Request $request): ResponseInterface
    {
        $psrRequest = $this->createPsrRequest($request);

        $handler = function (RequestInterface $r): ResponseInterface {
            try {
                return $this->httpClient->sendRequest($r);
            } catch (ClientExceptionInterface $e) {
                throw $e;
            }
        };

        try {
            $response = $this->stack->dispatch($psrRequest, $handler);
        } catch (ClientExceptionInterface $e) {
            throw new TransportException(
                'HTTP transport failure: ' . $e->getMessage(),
                previous: $e,
            );
        }

        $this->assertSuccessful($response);

        return $response;
    }

    private function createPsrRequest(Request $request): RequestInterface
    {
        $uri = $this->buildUri($request->path, $request->query);
        $psrRequest = $this->requestFactory->createRequest($request->method, $uri);

        $psrRequest = $psrRequest
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Billbee-Api-Key', $this->config->apiKey)
            ->withHeader(
                'Authorization',
                'Basic ' . base64_encode($this->config->username . ':' . $this->config->apiPassword),
            );

        foreach ($request->headers as $name => $value) {
            $psrRequest = $psrRequest->withHeader($name, $value);
        }

        if ($request->body !== null) {
            if (!$psrRequest->hasHeader('Content-Type')) {
                $psrRequest = $psrRequest->withHeader('Content-Type', 'application/json');
            }

            $psrRequest = $psrRequest->withBody($this->streamFactory->createStream($request->body));
        }

        return $psrRequest;
    }

    /**
     * Joins the configured base URL with a relative path, then appends the query.
     *
     * @param array<string, mixed> $query
     */
    private function buildUri(string $path, array $query): string
    {
        $uri = rtrim($this->config->baseUrl, '/') . '/' . ltrim($path, '/');
        $queryString = self::buildQueryString($query);

        if ($queryString !== '') {
            $uri .= (str_contains($uri, '?') ? '&' : '?') . $queryString;
        }

        return $uri;
    }

    /**
     * Billbee expects repeated bracketed keys for list params (shopId[]=1&shopId[]=2),
     * which is exactly what http_build_query emits once the numeric indices are
     * stripped. Booleans become true/false, dates ISO-8601, nulls are dropped.
     *
     * @param array<string, mixed> $query
     */
    public static function buildQueryString(array $query): string
    {
        $normalized = [];

        foreach ($query as $key => $value) {
            if ($value === null || $value === []) {
                continue;
            }

            $normalized[$key] = self::normalizeQueryValue($value);
        }

        if ($normalized === []) {
            return '';
        }

        $encoded = http_build_query($normalized, '', '&', PHP_QUERY_RFC3986);

        // Billbee expects shopId%5B%5D=1, not the indexed shopId%5B0%5D=1.
        return (string) preg_replace('/%5B\d+%5D=/', '%5B%5D=', $encoded);
    }

    private static function normalizeQueryValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(static fn (mixed $v): mixed => self::normalizeQueryValue($v), array_values($value));
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        return $value;
    }

    /**
     * @throws \BillbeeDe\BillbeeAPI\Exception\BillbeeException
     */
    private function assertSuccessful(ResponseInterface $response): void
    {
        $status = $response->getStatusCode();

        if ($status < 400) {
            return;
        }

        $requestId = $this->extractRequestId($response);
        $body = $this->readBody($response);

        throw match (true) {
            $status === 401, $status === 403 => new AuthenticationException(
                "Authentication failed with status {$status}.",
                $status,
                $requestId,
                $body,
            ),
            $status === 404 => new NotFoundException(
                'The requested resource was not found.',
                $status,
                $requestId,
                $body,
            ),
            $status === 429 => new RateLimitException(
                'API rate limit exceeded.',
                $this->parseRetryAfter($response),
                $status,
                $requestId,
                $body,
            ),
            $status === 400, $status === 422 => new ValidationException(
                "The request was rejected as invalid (status {$status}).",
                $this->parseValidationErrors($body),
                $status,
                $requestId,
                $body,
            ),
            $status >= 500 => new ServerException(
                "The Billbee API returned a server error (status {$status}).",
                $status,
                $requestId,
                $body,
            ),
            default => new ApiException(
                "The Billbee API returned an unexpected status {$status}.",
                0,
                null,
                $status,
                $requestId,
                $body,
            ),
        };
    }

    private function extractRequestId(ResponseInterface $response): ?string
    {
        foreach (self::REQUEST_ID_HEADERS as $header) {
            $value = $response->getHeaderLine($header);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function parseRetryAfter(ResponseInterface $response): ?int
    {
        $value = trim($response->getHeaderLine('Retry-After'));

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        $delta = $date->getTimestamp() - time();

        return $delta > 0 ? $delta : 0;
    }

    /**
     * Best-effort extraction of field errors from a Billbee error envelope.
     *
     * @return array<string, list<string>>
     */
    private function parseValidationErrors(?string $body): array
    {
        if ($body === null || $body === '') {
            return [];
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            return [];
        }

        $candidates = $decoded['Errors'] ?? $decoded['errors'] ?? $decoded['ModelState'] ?? null;

        if (!is_array($candidates)) {
            $message = $decoded['ErrorMessage'] ?? $decoded['Message'] ?? null;

            return is_string($message) && $message !== '' ? ['_' => [$message]] : [];
        }

        $errors = [];

        foreach ($candidates as $field => $messages) {
            $key = is_string($field) ? $field : '_';
            $list = is_array($messages) ? array_values($messages) : [$messages];

            $errors[$key] = array_map(
                static fn (mixed $m): string => is_string($m) ? $m : json_encode($m, JSON_THROW_ON_ERROR),
                $list,
            );
        }

        return $errors;
    }

    private function readBody(ResponseInterface $response): string
    {
        $stream = $response->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
            $contents = $stream->getContents();
            $stream->rewind();

            return $contents;
        }

        return $stream->getContents();
    }
}
