<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeDateFormat;
use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeIgnore;
use ReflectionClass;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface as SymfonySerializerInterface;

/**
 * Decorates Symfony's (final) ObjectNormalizer with two Billbee behaviours:
 *
 *  - #[BillbeeIgnore] properties are stripped from the wire payload.
 *  - #[BillbeeDateFormat] pins a property's serialization format, so the handful
 *    of fields that Billbee echoes in a non-DATE_ATOM shape keep emitting exactly
 *    what v3 emitted. Deserialization stays lenient regardless.
 */
final class BillbeeObjectNormalizer implements NormalizerInterface, DenormalizerInterface, SerializerAwareInterface
{
    /** @var array<class-string, array<string, BillbeeDateFormat>> */
    private static array $formats = [];

    /** @var array<class-string, list<string>> */
    private static array $ignored = [];

    /** @var array<class-string, array<string, string>> */
    private static array $scalars = [];

    public function __construct(
        private readonly ObjectNormalizer $inner,
        private readonly BillbeeNameConverter $nameConverter = new BillbeeNameConverter(),
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return \ArrayObject<string, mixed>|array<mixed>|string|int|float|bool|null
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): \ArrayObject|array|string|int|float|bool|null
    {
        $normalized = $this->inner->normalize($data, $format, $context);

        if (!is_array($normalized) || !is_object($data)) {
            return $normalized;
        }

        $class = $data::class;

        foreach (self::ignoredFor($class) as $property) {
            unset($normalized[$this->nameConverter->normalize($property, $class, $format, $context)]);
        }

        foreach (self::formatsFor($class) as $property => $dateFormat) {
            $wire = $this->nameConverter->normalize($property, $class, $format, $context);

            if (!array_key_exists($wire, $normalized)) {
                continue;
            }

            $value = $this->readRaw($data, $property);

            if (!$value instanceof \DateTimeInterface) {
                continue;
            }

            $date = \DateTimeImmutable::createFromInterface($value);

            if ($dateFormat->timezone !== null) {
                $date = $date->setTimezone(new \DateTimeZone($dateFormat->timezone));
            }

            $normalized[$wire] = $date->format($dateFormat->format);
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $this->inner->supportsNormalization($data, $format, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        if (is_array($data) && class_exists($type)) {
            /** @var array<string, mixed> $payload */
            $payload = $data;

            foreach (self::ignoredFor($type) as $property) {
                unset($payload[$this->nameConverter->normalize($property, $type, $format, $context)]);
            }

            $data = $this->coerceScalars($payload, $type, $format, $context);
        }

        return $this->inner->denormalize($data, $type, $format, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $this->inner->supportsDenormalization($data, $type, $format, $context);
    }

    /**
     * @return array<class-string|string, bool|null>
     */
    public function getSupportedTypes(?string $format): array
    {
        return $this->inner->getSupportedTypes($format);
    }

    /**
     * The decorated normalizer needs the serializer to recurse into nested
     * objects; the Serializer only injects into top-level normalizers, so
     * forward it through.
     */
    public function setSerializer(SymfonySerializerInterface $serializer): void
    {
        $this->inner->setSerializer($serializer);
    }

    /**
     * Billbee is loose about scalar types on the wire: Order.Id arrives as an int
     * for partner orders and as a string elsewhere, and numbers show up quoted.
     * JMS coerced these silently, so refusing them now would be a regression.
     *
     * Only lossless scalar->scalar widening is applied; anything else is left for
     * the inner normalizer to reject.
     *
     * @param array<string, mixed> $data
     * @param class-string $type
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function coerceScalars(array $data, string $type, ?string $format, array $context): array
    {
        foreach (self::scalarTypesFor($type) as $property => $target) {
            $wire = $this->nameConverter->normalize($property, $type, $format, $context);

            if (!array_key_exists($wire, $data)) {
                continue;
            }

            $value = $data[$wire];

            if ($value === null || is_array($value) || is_object($value)) {
                continue;
            }

            $data[$wire] = match ($target) {
                'string' => is_bool($value) ? $value : (is_scalar($value) ? (string) $value : $value),
                'int' => is_int($value) ? $value
                    : (is_numeric($value) && (float) $value === floor((float) $value) ? (int) $value : $value),
                'float' => is_numeric($value) ? (float) $value : $value,
                default => $value,
            };
        }

        return $data;
    }

    /**
     * property => scalar type name, for properties declared as a (nullable) scalar.
     *
     * @param class-string $class
     * @return array<string, string>
     */
    private static function scalarTypesFor(string $class): array
    {
        if (isset(self::$scalars[$class])) {
            return self::$scalars[$class];
        }

        $scalars = [];

        if (!class_exists($class) && !interface_exists($class)) {
            return self::$scalars[$class] = [];
        }

        $reflection = new ReflectionClass($class);

        foreach ($reflection->getProperties() as $property) {
            $propertyType = $property->getType();

            if (!$propertyType instanceof \ReflectionNamedType) {
                continue;
            }

            $name = $propertyType->getName();

            if (in_array($name, ['string', 'int', 'float'], true)) {
                $scalars[$property->getName()] = $name;
            }
        }

        return self::$scalars[$class] = $scalars;
    }

    private function readRaw(object $object, string $property): mixed
    {
        if (!property_exists($object, $property)) {
            return null;
        }

        $reflection = new \ReflectionProperty($object, $property);

        return $reflection->isInitialized($object) ? $reflection->getValue($object) : null;
    }

    /**
     * @param class-string $class
     * @return array<string, BillbeeDateFormat>
     */
    private static function formatsFor(string $class): array
    {
        return self::$formats[$class] ??= self::hydrate($class)[0];
    }

    /**
     * @param class-string $class
     * @return list<string>
     */
    private static function ignoredFor(string $class): array
    {
        return self::$ignored[$class] ??= self::hydrate($class)[1];
    }

    /**
     * Read both attributes off a class once and cache them.
     *
     * @param class-string $class
     * @return array{0: array<string, BillbeeDateFormat>, 1: list<string>}
     */
    private static function hydrate(string $class): array
    {
        $formats = [];
        $ignored = [];

        if (!class_exists($class) && !interface_exists($class)) {
            return self::remember($class, [], []);
        }

        $reflection = new ReflectionClass($class);

        /** @var array<string, list<\ReflectionProperty|\ReflectionParameter>> $sources */
        $sources = [];

        foreach ($reflection->getProperties() as $property) {
            $sources[$property->getName()][] = $property;
        }

        $constructor = $reflection->getConstructor();

        if ($constructor !== null) {
            foreach ($constructor->getParameters() as $parameter) {
                $sources[$parameter->getName()][] = $parameter;
            }
        }

        foreach ($sources as $name => $reflectors) {
            foreach ($reflectors as $reflector) {
                if (!isset($formats[$name]) && ($found = $reflector->getAttributes(BillbeeDateFormat::class)) !== []) {
                    $formats[$name] = $found[0]->newInstance();
                }

                if (!in_array($name, $ignored, true) && $reflector->getAttributes(BillbeeIgnore::class) !== []) {
                    $ignored[] = $name;
                }
            }
        }

        return self::remember($class, $formats, $ignored);
    }

    /**
     * @param class-string $class
     * @param array<string, BillbeeDateFormat> $formats
     * @param list<string> $ignored
     * @return array{0: array<string, BillbeeDateFormat>, 1: list<string>}
     */
    private static function remember(string $class, array $formats, array $ignored): array
    {
        self::$formats[$class] = $formats;
        self::$ignored[$class] = $ignored;

        return [$formats, $ignored];
    }

    /**
     * Drop the reflection cache. Intended for tests only.
     */
    public static function clearCache(): void
    {
        self::$formats = [];
        self::$ignored = [];
        self::$scalars = [];
    }
}
