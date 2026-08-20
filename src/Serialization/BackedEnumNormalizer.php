<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BackedEnum;
use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Backed enums map by value in both directions.
 *
 * An unknown value throws SerializationException naming the offending value.
 * v3 silently fell back to the enum's default case, which hid genuine API
 * changes and mapping bugs, so that behaviour is deliberately not preserved.
 */
final class BackedEnumNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): int|string|null
    {
        if ($data === null) {
            return null;
        }

        if (!$data instanceof BackedEnum) {
            throw new SerializationException(
                sprintf('Expected a backed enum, got "%s".', get_debug_type($data)),
            );
        }

        return $data->value;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof BackedEnum;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): ?BackedEnum
    {
        if ($data === null || $data === '') {
            return null;
        }

        if ($data instanceof BackedEnum) {
            return $data;
        }

        /** @var class-string<BackedEnum> $type */
        $backingType = (string) (new \ReflectionEnum($type))->getBackingType();

        $candidate = $data;

        if ($backingType === 'int' && is_string($data) && preg_match('/^-?\d+$/', $data) === 1) {
            $candidate = (int) $data;
        } elseif ($backingType === 'string' && (is_int($data) || is_float($data))) {
            $candidate = (string) $data;
        } elseif ($backingType === 'int' && is_float($data) && floor($data) === $data) {
            $candidate = (int) $data;
        }

        if (!is_int($candidate) && !is_string($candidate)) {
            throw $this->unknown($data, $type, $context);
        }

        $case = $type::tryFrom($candidate);

        if ($case === null) {
            throw $this->unknown($data, $type, $context);
        }

        return $case;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_subclass_of($type, BackedEnum::class);
    }

    /**
     * @return array<class-string|string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [BackedEnum::class => true];
    }

    /**
     * @param class-string<BackedEnum> $type
     * @param array<string, mixed> $context
     */
    private function unknown(mixed $data, string $type, array $context): SerializationException
    {
        $rendered = is_scalar($data) ? var_export($data, true) : get_debug_type($data);

        $known = array_map(
            static fn (BackedEnum $case): string => var_export($case->value, true),
            $type::cases(),
        );

        $path = $context['billbee_property_path'] ?? null;

        return new SerializationException(sprintf(
            'Unknown value %s for enum %s%s. Known values: %s.',
            $rendered,
            $type,
            is_string($path) ? sprintf(' at property "%s"', $path) : '',
            $known === [] ? '(none)' : implode(', ', $known),
        ));
    }
}
