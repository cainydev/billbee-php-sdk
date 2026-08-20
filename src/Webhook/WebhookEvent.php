<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Webhook;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use DateTimeImmutable;
use Throwable;

/**
 * A single, already-authenticated webhook delivery.
 *
 * Instances only ever come out of {@see WebhookVerifier::parse()}, which
 * verifies the HMAC signature *before* decoding. Constructing one directly from
 * an untrusted body bypasses that check — don't.
 *
 * `$payload` is the full decoded envelope, so anything this object does not
 * promote to a named property is still reachable.
 */
final readonly class WebhookEvent
{
    /**
     * @param array<string, mixed> $payload the full decoded webhook body
     */
    public function __construct(
        public string $id,
        public string $type,
        public DateTimeImmutable $createdAt,
        public array $payload = [],
        public ?int $shopId = null,
        public ?int $orderId = null,
    ) {
    }

    /**
     * Build an event from the decoded webhook envelope.
     *
     * Billbee is inconsistent about casing between endpoints (`Id` vs `id`),
     * so every key is looked up case-insensitively and a couple of plausible
     * aliases are accepted. Missing or unusable fields raise
     * SerializationException rather than defaulting, so a malformed delivery is
     * loud instead of silently becoming an event with an empty id.
     *
     * @param array<string, mixed> $data
     * @throws SerializationException
     */
    public static function fromArray(array $data): self
    {
        $lookup = self::caseInsensitive($data);

        return new self(
            id: self::requireString($lookup, ['id', 'eventid', 'deliveryid']),
            type: self::requireString($lookup, ['type', 'eventtype', 'event', 'name']),
            createdAt: self::requireDate($lookup, ['createdat', 'created', 'timestamp', 'date']),
            payload: $data,
            shopId: self::optionalInt($lookup, ['shopid']),
            orderId: self::optionalInt($lookup, ['orderid']),
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed> keys lower-cased
     */
    private static function caseInsensitive(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $out[strtolower($key)] = $value;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $lookup
     * @param list<string> $keys
     * @throws SerializationException
     */
    private static function requireString(array $lookup, array $keys): string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $lookup)) {
                continue;
            }

            $value = $lookup[$key];

            // Ints are accepted because Billbee sends numeric ids unquoted in
            // some payloads; bools/arrays are not a plausible id or type.
            if (is_string($value) && $value !== '') {
                return $value;
            }

            if (is_int($value)) {
                return (string) $value;
            }
        }

        throw new SerializationException(sprintf(
            'Webhook payload is missing a usable "%s" field.',
            $keys[0],
        ));
    }

    /**
     * @param array<string, mixed> $lookup
     * @param list<string> $keys
     * @throws SerializationException
     */
    private static function requireDate(array $lookup, array $keys): DateTimeImmutable
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $lookup)) {
                continue;
            }

            $value = $lookup[$key];

            if ($value instanceof DateTimeImmutable) {
                return $value;
            }

            // Unix timestamp, seconds.
            if (is_int($value)) {
                return (new DateTimeImmutable())->setTimestamp($value);
            }

            if (!is_string($value) || $value === '') {
                continue;
            }

            try {
                return new DateTimeImmutable($value);
            } catch (Throwable $e) {
                throw new SerializationException(
                    sprintf('Webhook payload has an unparseable "%s" value: "%s".', $key, $value),
                    previous: $e,
                );
            }
        }

        throw new SerializationException(sprintf(
            'Webhook payload is missing a usable "%s" field.',
            $keys[0],
        ));
    }

    /**
     * @param array<string, mixed> $lookup
     * @param list<string> $keys
     */
    private static function optionalInt(array $lookup, array $keys): ?int
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $lookup)) {
                continue;
            }

            $value = $lookup[$key];

            if (is_int($value)) {
                return $value;
            }

            if (is_string($value) && $value !== '' && ctype_digit(ltrim($value, '-'))) {
                return (int) $value;
            }
        }

        return null;
    }
}
