<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Contract\SerializerInterface;
use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use JsonException;
use Symfony\Component\Serializer\Serializer as SymfonySerializer;

/**
 * Thin wrapper over symfony/serializer speaking the Billbee wire format.
 *
 * JSON encoding/decoding is done here rather than through symfony's JsonEncoder
 * so that flags (notably JSON_PRESERVE_ZERO_FRACTION, which matters for the
 * money fields) and error handling are under our control.
 */
final readonly class Serializer implements SerializerInterface
{
    private const int ENCODE_FLAGS = JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_THROW_ON_ERROR;

    public function __construct(
        private SymfonySerializer $serializer,
        private bool $pretty = false,
    ) {
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    public function deserialize(string $json, string $type): mixed
    {
        return $this->denormalize($this->decode($json), $type);
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return list<T>
     */
    public function deserializeList(string $json, string $type): array
    {
        $decoded = $this->decode($json);

        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new SerializationException(sprintf(
                'Expected a JSON array of %s, got %s.',
                $type,
                is_array($decoded) ? 'a JSON object' : get_debug_type($decoded),
            ), responseBody: $json);
        }

        $result = [];

        foreach ($decoded as $item) {
            $result[] = $this->denormalize($item, $type);
        }

        return $result;
    }

    /**
     * Denormalize an already-decoded value (array/scalar) into a model.
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    public function denormalize(mixed $data, string $type): mixed
    {
        try {
            /** @var T $object */
            $object = $this->serializer->denormalize($data, $type, null, [
                'billbee_target_type' => $type,
            ]);

            return $object;
        } catch (\Throwable $e) {
            // Nested normalizers already raise SerializationException with a
            // precise message (bad date, unknown enum) — let those through.
            if ($e instanceof SerializationException) {
                throw $e;
            }

            throw new SerializationException(
                sprintf('Failed to deserialize %s: %s', $type, $e->getMessage()),
                previous: $e,
            );
        }
    }

    /**
     * @param list<mixed> $data
     * @param class-string $type
     * @return list<mixed>
     */
    public function denormalizeList(array $data, string $type): array
    {
        $result = [];

        foreach ($data as $item) {
            $result[] = $this->denormalize($item, $type);
        }

        return $result;
    }

    public function serialize(mixed $data): string
    {
        $normalized = $this->normalizeValue($data);

        try {
            $flags = self::ENCODE_FLAGS | ($this->pretty ? JSON_PRETTY_PRINT : 0);

            return json_encode($normalized, $flags);
        } catch (JsonException $e) {
            throw new SerializationException(
                'Failed to encode value as JSON: ' . $e->getMessage(),
                previous: $e,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $data): array
    {
        $normalized = $this->normalizeValue($data);

        if (!is_array($normalized)) {
            throw new SerializationException(sprintf(
                'Expected the value to normalize to an array, got %s.',
                get_debug_type($normalized),
            ));
        }

        /** @var array<string, mixed> $normalized */
        return $normalized;
    }

    private function normalizeValue(mixed $data): mixed
    {
        if ($data === null || is_scalar($data)) {
            return $data;
        }

        try {
            $normalized = $this->serializer->normalize($data, null, [
                'skip_null_values' => true,
            ]);
        } catch (\Throwable $e) {
            if ($e instanceof SerializationException) {
                throw $e;
            }

            throw new SerializationException(
                sprintf('Failed to serialize %s: %s', get_debug_type($data), $e->getMessage()),
                previous: $e,
            );
        }

        return $normalized;
    }

    private function decode(string $json): mixed
    {
        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new SerializationException(
                'Failed to decode JSON: ' . $e->getMessage(),
                responseBody: $json,
                previous: $e,
            );
        }
    }
}
