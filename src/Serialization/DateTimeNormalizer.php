<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\Serializer\Exception\InvalidArgumentException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Lenient-in, strict-out date handling for the Billbee wire format.
 *
 * Accepts the formats the API actually emits:
 *  - ISO-8601 / RFC3339            `2020-01-02T03:04:05+01:00`, `...Z`, with or without fraction
 *  - SQL-ish                       `2020-01-02 03:04:05`
 *  - date only                     `2020-01-02`
 *  - .NET JSON dates               `/Date(1577934245000)/`, `/Date(1577934245000+0100)/`
 *  - unix timestamps (int/numeric) seconds or milliseconds
 *  - empty string / null           -> null
 *
 * Anything else present but unparseable throws SerializationException.
 *
 * Always produces DateTimeImmutable. Serializes with DATE_ATOM.
 */
final class DateTimeNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * Formats tried in order, strictly (no fallback parsing of leftovers).
     */
    private const array FORMATS = [
        DateTimeInterface::ATOM,
        'Y-m-d\TH:i:s.uP',
        'Y-m-d\TH:i:s.u\Z',
        'Y-m-d\TH:i:s.u',
        'Y-m-d\TH:i:s\Z',
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s',
        'Y-m-d\TH:i',
        'Y-m-d H:i:s.u',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
        'Y-m-d',
        'd.m.Y H:i:s',
        'd.m.Y',
        'Y/m/d H:i:s',
        'Y/m/d',
    ];

    /**
     * @param array<string, mixed> $context
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): ?string
    {
        if ($data === null) {
            return null;
        }

        if (!$data instanceof DateTimeInterface) {
            throw new InvalidArgumentException('The object must implement DateTimeInterface.');
        }

        $format = $context[self::class . '::format'] ?? DateTimeInterface::ATOM;

        return $data->format(is_string($format) ? $format : DateTimeInterface::ATOM);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof DateTimeInterface;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): ?DateTimeImmutable
    {
        $path = $context['billbee_property_path'] ?? null;

        return self::parse($data, is_string($path) ? $path : null);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_a($type, DateTimeInterface::class, true)
            || $type === DateTimeImmutable::class
            || $type === \DateTime::class;
    }

    /**
     * @return array<class-string|string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            DateTimeInterface::class => true,
            DateTimeImmutable::class => true,
            \DateTime::class => true,
        ];
    }

    /**
     * Parse any Billbee-emitted date representation into a DateTimeImmutable.
     *
     * Accepted forms are the .NET shapes `/Date(1577934245000)/` and
     * `/Date(1577934245000+0100)/`, a bare numeric epoch string, each format in
     * self::FORMATS, and finally anything PHP's lenient constructor accepts.
     * That last path is validated afterwards, because the constructor also
     * accepts garbage.
     *
     * @throws SerializationException when a value is present but unparseable
     */
    public static function parse(mixed $value, ?string $path = null): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (is_int($value) || is_float($value)) {
            return self::fromTimestamp((int) $value);
        }

        if (!is_string($value)) {
            throw self::fail($value, $path);
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('#^/Date\((-?\d+)([+-]\d{4})?\)/$#', $value, $matches) === 1) {
            $date = self::fromTimestamp((int) $matches[1]);

            if (($matches[2] ?? '') !== '') {
                $date = $date->setTimezone(new DateTimeZone($matches[2]));
            }

            return $date;
        }

        if (preg_match('/^-?\d{9,}$/', $value) === 1) {
            return self::fromTimestamp((int) $value);
        }

        foreach (self::FORMATS as $candidate) {
            $parsed = DateTimeImmutable::createFromFormat($candidate, $value);

            if ($parsed !== false) {
                $errors = DateTimeImmutable::getLastErrors();

                if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                    // A format without 'H' would otherwise inherit the current time-of-day.
                    if (!str_contains($candidate, 'H')) {
                        $parsed = $parsed->setTime(0, 0);
                    }

                    return $parsed;
                }
            }
        }

        try {
            $parsed = new DateTimeImmutable($value);
        } catch (\Throwable $e) {
            throw self::fail($value, $path, $e);
        }

        $errors = DateTimeImmutable::getLastErrors();

        if ($errors !== false && ($errors['error_count'] > 0 || $errors['warning_count'] > 0)) {
            throw self::fail($value, $path);
        }

        return $parsed;
    }

    /**
     * A magnitude beyond 100_000_000_000 means .NET-style epoch milliseconds
     * rather than seconds.
     */
    private static function fromTimestamp(int $timestamp): DateTimeImmutable
    {
        if (abs($timestamp) > 100_000_000_000) {
            $seconds = intdiv($timestamp, 1000);
            $millis = abs($timestamp % 1000);

            $date = (new DateTimeImmutable('@' . $seconds))->setTimezone(new DateTimeZone('UTC'));

            if ($millis !== 0) {
                $date = DateTimeImmutable::createFromFormat(
                    'U.u',
                    sprintf('%d.%03d', $seconds, $millis),
                );

                if ($date === false) {
                    return (new DateTimeImmutable('@' . $seconds))->setTimezone(new DateTimeZone('UTC'));
                }

                $date = $date->setTimezone(new DateTimeZone('UTC'));
            }

            return $date;
        }

        return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'));
    }

    private static function fail(mixed $value, ?string $path, ?\Throwable $previous = null): SerializationException
    {
        $rendered = is_scalar($value) ? var_export($value, true) : get_debug_type($value);

        return new SerializationException(
            sprintf(
                'Unable to parse date value %s%s. Expected an ISO-8601 date, "Y-m-d H:i:s", '
                . 'a .NET "/Date(...)/" value, a unix timestamp, or an empty string.',
                $rendered,
                $path !== null ? sprintf(' for property "%s"', $path) : '',
            ),
            previous: $previous,
        );
    }
}
