<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http\Middleware;

use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use BillbeeDe\BillbeeAPI\Http\Clock;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use BillbeeDe\BillbeeAPI\Http\Sleeper;
use DateTimeImmutable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Sits outside the rate-limit and logging middleware, so every attempt is
 * separately paced and logged.
 */
final readonly class RetryMiddleware implements MiddlewareInterface
{
    /**
     * Methods safe to replay: RFC 9110 idempotent methods. POST/PATCH are excluded
     * because a replay can duplicate a side effect that already succeeded.
     *
     * @var list<string>
     */
    private const array IDEMPOTENT_METHODS = ['GET', 'PUT', 'DELETE', 'HEAD', 'OPTIONS', 'TRACE'];

    public function __construct(
        private RetryPolicy $policy,
        private Sleeper $sleeper,
        private ?Clock $clock = null,
    ) {
    }

    public function process(RequestInterface $request, callable $next): ResponseInterface
    {
        $body = $request->getBody();
        $rewindable = $body->isSeekable();
        $attempt = 0;

        while (true) {
            ++$attempt;

            if ($attempt > 1 && $rewindable) {
                $body->rewind();
            }

            try {
                $response = $next($request);
            } catch (ClientExceptionInterface $e) {
                if (!$this->shouldRetryThrowable($request, $attempt, $e)) {
                    throw $e;
                }

                $this->sleeper->sleep($this->policy->delayFor($attempt));

                continue;
            }

            $status = $response->getStatusCode();

            if (!$this->shouldRetryResponse($request, $attempt, $status)) {
                return $response;
            }

            $this->sleeper->sleep(
                $this->policy->delayFor($attempt, $this->parseRetryAfter($response)),
            );
        }
    }

    /**
     * Non-idempotent methods replay only on 429, where the server states
     * outright that it did not process the request.
     */
    private function shouldRetryResponse(RequestInterface $request, int $attempt, int $status): bool
    {
        if (!$this->policy->shouldRetry($attempt, $status, null)) {
            return false;
        }

        if (!$this->isIdempotent($request) && $status !== 429) {
            return false;
        }

        return true;
    }

    /**
     * For non-idempotent methods only a failure that provably happened BEFORE
     * the request was put on the wire is safe to replay. PSR-18 models that as
     * RequestExceptionInterface (malformed request, never sent), whereas a
     * NetworkExceptionInterface may have been sent and lost its response.
     */
    private function shouldRetryThrowable(RequestInterface $request, int $attempt, Throwable $e): bool
    {
        if (!$this->policy->shouldRetry($attempt, null, $e)) {
            return false;
        }

        if ($this->isIdempotent($request)) {
            return true;
        }

        return $e instanceof RequestExceptionInterface
            && !$e instanceof NetworkExceptionInterface;
    }

    private function isIdempotent(RequestInterface $request): bool
    {
        return in_array(strtoupper($request->getMethod()), self::IDEMPOTENT_METHODS, true);
    }

    /**
     * Accepts both RFC 9110 forms: delta-seconds and an HTTP-date.
     */
    private function parseRetryAfter(ResponseInterface $response): ?int
    {
        $value = trim($response->getHeaderLine('Retry-After'));

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $date = $this->parseHttpDate($value);

        if ($date === null) {
            return null;
        }

        $now = $this->wallClockNow();
        $delta = $date->getTimestamp() - $now;

        return $delta > 0 ? $delta : 0;
    }

    private function parseHttpDate(string $value): ?DateTimeImmutable
    {
        // IMF-fixdate is spelled out because DATE_RFC7231 is deprecated in PHP 8.5.
        $formats = ['D, d M Y H:i:s \G\M\T', DATE_RFC850, DATE_RFC1123, 'D M j H:i:s Y'];

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('GMT'));

            if ($date instanceof DateTimeImmutable) {
                return $date;
            }
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Retry-After HTTP-dates are absolute wall-clock instants, so they cannot be
     * compared against the monotonic Clock used for pacing. The injected Clock is
     * consulted only so tests can pin "now"; a FakeClock returning a Unix-epoch
     * value makes HTTP-date handling fully deterministic.
     */
    private function wallClockNow(): int
    {
        return $this->clock !== null ? (int) $this->clock->now() : time();
    }
}
