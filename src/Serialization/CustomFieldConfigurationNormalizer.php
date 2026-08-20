<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Model\CustomFieldDefinition;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * The `Configuration` blob on a CustomFieldDefinition is a free-form map, except
 * that Billbee encodes its `Choices` entry as a single newline-delimited string
 * while callers want a list. Mirrors v3's DefinitionConfigTransformer.
 *
 * Implemented as a normalizer rather than a top-level hook because
 * CustomFieldDefinition also appears nested (e.g. ProductCustomField::$definition).
 */
final class CustomFieldConfigurationNormalizer implements
    NormalizerInterface,
    DenormalizerInterface,
    NormalizerAwareInterface,
    DenormalizerAwareInterface
{
    use NormalizerAwareTrait;
    use DenormalizerAwareTrait;

    private const string SENTINEL = self::class . '::handled';

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $context[self::SENTINEL] = true;

        /** @var array<string, mixed> $normalized */
        $normalized = $this->normalizer->normalize($data, $format, $context);

        $configuration = $normalized['Configuration'] ?? null;

        if (is_array($configuration)) {
            /** @var array<string, mixed> $configuration */
            $normalized['Configuration'] = self::choicesToWire($configuration);
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CustomFieldDefinition && !($context[self::SENTINEL] ?? false);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        if (is_array($data)) {
            $configuration = $data['Configuration'] ?? null;

            if (is_array($configuration)) {
                /** @var array<string, mixed> $configuration */
                $data['Configuration'] = self::choicesToPhp($configuration);
            }
        }

        $context[self::SENTINEL] = true;

        return $this->denormalizer->denormalize($data, $type, $format, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_a($type, CustomFieldDefinition::class, true) && !($context[self::SENTINEL] ?? false);
    }

    /**
     * Marked uncacheable because support depends on the context sentinel.
     *
     * @return array<class-string|string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [CustomFieldDefinition::class => false];
    }

    /**
     * Wire -> PHP: split the newline-delimited Choices string into a list.
     *
     * @param array<string, mixed> $configuration
     * @return array<string, mixed>
     */
    public static function choicesToPhp(array $configuration): array
    {
        if (isset($configuration['Choices']) && !is_array($configuration['Choices'])) {
            $choices = is_string($configuration['Choices']) ? $configuration['Choices'] : '';
            $configuration['Choices'] = explode("\n", $choices);
        }

        return $configuration;
    }

    /**
     * PHP -> wire: join the Choices list back into a newline-delimited string.
     *
     * @param array<string, mixed> $configuration
     * @return array<string, mixed>
     */
    public static function choicesToWire(array $configuration): array
    {
        if (isset($configuration['Choices']) && is_array($configuration['Choices'])) {
            $choices = array_map(
                static fn (mixed $choice): string => is_scalar($choice) ? (string) $choice : '',
                $configuration['Choices'],
            );

            $configuration['Choices'] = implode("\n", $choices);
        }

        return $configuration;
    }
}
