<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Contract\SerializerInterface;
use Symfony\Component\PropertyInfo\Extractor\ConstructorExtractor;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer as SymfonySerializer;

/**
 * Builds the Billbee serializer.
 *
 * The underlying symfony/serializer instance is expensive to assemble (metadata
 * factory, property-info extractors, docblock parsing) so it is built once and
 * shared. Per-class metadata is then cached inside the metadata factory and the
 * BillbeeNameConverter for the lifetime of the process.
 */
final class SerializerFactory
{
    private static ?Serializer $instance = null;

    private static ?Serializer $pretty = null;

    /**
     * The shared, process-wide serializer. Prefer this over create().
     */
    public static function default(): SerializerInterface
    {
        return self::$instance ??= self::build(false);
    }

    /**
     * A serializer that emits pretty-printed JSON. Also shared.
     */
    public static function pretty(): SerializerInterface
    {
        return self::$pretty ??= self::build(true);
    }

    /**
     * Alias for default(), kept so callers reading like a factory still work.
     */
    public static function create(): SerializerInterface
    {
        return self::default();
    }

    public static function createPretty(): SerializerInterface
    {
        return self::pretty();
    }

    /**
     * Drop the shared instances. Intended for tests only.
     */
    public static function reset(): void
    {
        self::$instance = null;
        self::$pretty = null;
        BillbeeNameConverter::clearCache();
        BillbeeObjectNormalizer::clearCache();
    }

    private static function build(bool $pretty): Serializer
    {
        $reflectionExtractor = new ReflectionExtractor();

        $docBlockExtractors = [];

        if (class_exists(PhpStanExtractor::class)) {
            $docBlockExtractors[] = new PhpStanExtractor();
        }

        if (class_exists(PhpDocExtractor::class)) {
            $docBlockExtractors[] = new PhpDocExtractor();
        }

        $propertyInfo = new PropertyInfoExtractor(
            listExtractors: [$reflectionExtractor],
            typeExtractors: [
                new ConstructorExtractor($docBlockExtractors === [] ? [$reflectionExtractor] : $docBlockExtractors),
                ...$docBlockExtractors,
                $reflectionExtractor,
            ],
            descriptionExtractors: [],
            accessExtractors: [$reflectionExtractor],
            initializableExtractors: [$reflectionExtractor],
        );

        $metadataFactory = new ClassMetadataFactory(new AttributeLoader());

        $objectNormalizer = new ObjectNormalizer(
            classMetadataFactory: $metadataFactory,
            nameConverter: new BillbeeNameConverter(),
            propertyTypeExtractor: $propertyInfo,
        );

        $normalizers = [
            new DateTimeNormalizer(),
            new CustomFieldConfigurationNormalizer(),
            new BackedEnumNormalizer(),
            new ArrayDenormalizer(),
            new BillbeeObjectNormalizer($objectNormalizer),
        ];

        return new Serializer(
            new SymfonySerializer($normalizers, []),
            $pretty,
        );
    }
}
