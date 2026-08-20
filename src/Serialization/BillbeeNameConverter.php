<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use ReflectionClass;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/**
 * Maps PHP property names onto Billbee's PascalCase wire names.
 *
 * Default rule: ucfirst($property) — `id` -> `Id`, `costPrice` -> `CostPrice`.
 * An explicit #[BillbeeProperty('SKU')] on the property (or on the promoted
 * constructor parameter) overrides that rule in both directions.
 *
 * Per-class maps are computed once via reflection and cached for the lifetime
 * of the process, so repeated (de)serialization never re-reads attributes.
 */
final class BillbeeNameConverter implements NameConverterInterface
{
    /**
     * class => [phpName => wireName]
     *
     * @var array<string, array<string, string>>
     */
    private static array $toWire = [];

    /**
     * class => [wireName => phpName]
     *
     * @var array<string, array<string, string>>
     */
    private static array $toPhp = [];

    /**
     * @param array<string, mixed> $context
     */
    public function normalize(
        string $propertyName,
        ?string $class = null,
        ?string $format = null,
        array $context = [],
    ): string {
        if ($class !== null) {
            $map = self::mapFor($class);

            if (isset($map[$propertyName])) {
                return $map[$propertyName];
            }
        }

        return self::defaultName($propertyName);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(
        string $propertyName,
        ?string $class = null,
        ?string $format = null,
        array $context = [],
    ): string {
        if ($class !== null) {
            self::mapFor($class);
            $reverse = self::$toPhp[$class] ?? [];

            if (isset($reverse[$propertyName])) {
                return $reverse[$propertyName];
            }
        }

        return lcfirst($propertyName);
    }

    /**
     * The default wire name for a property with no explicit attribute.
     */
    public static function defaultName(string $propertyName): string
    {
        return ucfirst($propertyName);
    }

    /**
     * Resolve (and cache) the phpName => wireName map for a class.
     *
     * The name-converter interface hands us an arbitrary ?string, so this
     * accepts any string and returns an empty map for anything unresolvable.
     *
     * @param string $class
     * @return array<string, string>
     */
    public static function mapFor(string $class): array
    {
        if (isset(self::$toWire[$class])) {
            return self::$toWire[$class];
        }

        $forward = [];

        if (!class_exists($class) && !interface_exists($class)) {
            return self::$toWire[$class] = self::$toPhp[$class] = [];
        }

        $reflection = new ReflectionClass($class);

        foreach ($reflection->getProperties() as $property) {
            $attributes = $property->getAttributes(BillbeeProperty::class);

            if ($attributes !== []) {
                $forward[$property->getName()] = $attributes[0]->newInstance()->name;
            }
        }

        // Promoted constructor parameters may carry the attribute on the parameter.
        $constructor = $reflection->getConstructor();

        if ($constructor !== null) {
            foreach ($constructor->getParameters() as $parameter) {
                if (isset($forward[$parameter->getName()])) {
                    continue;
                }

                $attributes = $parameter->getAttributes(BillbeeProperty::class);

                if ($attributes !== []) {
                    $forward[$parameter->getName()] = $attributes[0]->newInstance()->name;
                }
            }
        }

        $reverse = [];

        foreach ($forward as $php => $wire) {
            $reverse[$wire] = $php;
        }

        self::$toPhp[$class] = $reverse;

        return self::$toWire[$class] = $forward;
    }

    /**
     * Drop the reflection cache. Intended for tests only.
     */
    public static function clearCache(): void
    {
        self::$toWire = [];
        self::$toPhp = [];
    }
}
