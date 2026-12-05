<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI;

use BillbeeDe\BillbeeAPI\Exception\ConfigurationException;
use BillbeeDe\BillbeeAPI\Http\RateLimiter;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final readonly class Config
{
    /**
     * @param int|null $requestsPerMinute Size of the default per-process token bucket; null disables pacing.
     * @param RateLimiter|null $rateLimiter Custom limiter (e.g. shared via Redis); takes precedence over $requestsPerMinute.
     */
    public function __construct(
        public string $username,
        public string $apiPassword,
        public string $apiKey,
        public string $baseUrl = 'https://api.billbee.io/api/v1/',
        public float $timeout = 30.0,
        public RetryPolicy $retryPolicy = new RetryPolicy(),
        public ?int $requestsPerMinute = 50,
        public bool $logRequests = false,
        public bool $logResponseBodies = false,
        public LoggerInterface $logger = new NullLogger(),
        public string $userAgent = 'cainy-billbee-php/4.1',
        public ?string $webhookSecret = null,
        public ?RateLimiter $rateLimiter = null,
    ) {
        if ($this->requestsPerMinute !== null && $this->requestsPerMinute < 1) {
            throw new ConfigurationException(
                'requestsPerMinute must be a positive integer or null to disable pacing, got: '
                . $this->requestsPerMinute,
            );
        }

        if ($this->timeout <= 0.0) {
            throw new ConfigurationException('timeout must be greater than zero.');
        }
    }

    public static function create(string $username, string $apiPassword, string $apiKey): self
    {
        return new self($username, $apiPassword, $apiKey);
    }

    /**
     * Generic immutable copy. Replaces the hand-written withX() methods.
     *
     * Usage: $config->with(logRequests: true, timeout: 5.0)
     *
     * @param mixed ...$overrides Named arguments matching constructor parameters.
     */
    public function with(mixed ...$overrides): self
    {
        /** @var array<string, mixed> $merged */
        $merged = get_object_vars($this);

        foreach ($overrides as $key => $value) {
            if (!is_string($key)) {
                throw new ConfigurationException(
                    'Config::with() accepts named arguments only; got a positional argument.',
                );
            }

            if (!array_key_exists($key, $merged)) {
                throw new ConfigurationException("Unknown config option: {$key}");
            }

            $merged[$key] = $value;
        }

        return new self(
            username: self::asString($merged, 'username'),
            apiPassword: self::asString($merged, 'apiPassword'),
            apiKey: self::asString($merged, 'apiKey'),
            baseUrl: self::asString($merged, 'baseUrl'),
            timeout: self::asFloat($merged, 'timeout'),
            retryPolicy: self::asRetryPolicy($merged),
            requestsPerMinute: self::asNullableInt($merged, 'requestsPerMinute'),
            logRequests: self::asBool($merged, 'logRequests'),
            logResponseBodies: self::asBool($merged, 'logResponseBodies'),
            logger: self::asLogger($merged),
            userAgent: self::asString($merged, 'userAgent'),
            webhookSecret: self::asNullableString($merged, 'webhookSecret'),
            rateLimiter: self::asRateLimiter($merged),
        );
    }

    /** @param array<string, mixed> $values */
    private static function asNullableString(array $values, string $key): ?string
    {
        $value = $values[$key] ?? null;

        if ($value === null || is_string($value)) {
            return $value;
        }

        throw self::badType($key, 'string|null', $value);
    }

    /** @param array<string, mixed> $values */
    private static function asString(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_string($value) ? $value : throw self::badType($key, 'string', $value);
    }

    /** @param array<string, mixed> $values */
    private static function asFloat(array $values, string $key): float
    {
        $value = $values[$key] ?? null;

        if (is_float($value)) {
            return $value;
        }

        return is_int($value) ? (float) $value : throw self::badType($key, 'float', $value);
    }

    /** @param array<string, mixed> $values */
    private static function asBool(array $values, string $key): bool
    {
        $value = $values[$key] ?? null;

        return is_bool($value) ? $value : throw self::badType($key, 'bool', $value);
    }

    /** @param array<string, mixed> $values */
    private static function asNullableInt(array $values, string $key): ?int
    {
        $value = $values[$key] ?? null;

        if ($value === null || is_int($value)) {
            return $value;
        }

        throw self::badType($key, 'int|null', $value);
    }

    /** @param array<string, mixed> $values */
    private static function asRetryPolicy(array $values): RetryPolicy
    {
        $value = $values['retryPolicy'] ?? null;

        return $value instanceof RetryPolicy
            ? $value
            : throw self::badType('retryPolicy', RetryPolicy::class, $value);
    }

    /** @param array<string, mixed> $values */
    private static function asRateLimiter(array $values): ?RateLimiter
    {
        $value = $values['rateLimiter'] ?? null;

        if ($value === null || $value instanceof RateLimiter) {
            return $value;
        }

        throw self::badType('rateLimiter', RateLimiter::class . '|null', $value);
    }

    /** @param array<string, mixed> $values */
    private static function asLogger(array $values): LoggerInterface
    {
        $value = $values['logger'] ?? null;

        return $value instanceof LoggerInterface
            ? $value
            : throw self::badType('logger', LoggerInterface::class, $value);
    }

    private static function badType(string $key, string $expected, mixed $actual): ConfigurationException
    {
        return new ConfigurationException(sprintf(
            'Config option "%s" must be of type %s, %s given.',
            $key,
            $expected,
            get_debug_type($actual),
        ));
    }
}
