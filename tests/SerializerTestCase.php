<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI;

use BillbeeDe\BillbeeAPI\Contract\SerializerInterface;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Round-trips a model against its recorded wire fixture in BOTH directions.
 *
 * The fixtures are real Billbee payloads, so an assertion failure here means
 * the wire format changed — treat it as data corruption, not a stale test.
 */
abstract class SerializerTestCase extends TestCase
{
    abstract public static function getFixturePath(): string;

    abstract public static function getExpectedObject(): mixed;

    /**
     * @return class-string
     */
    public static function getTargetType(): string
    {
        $method = new ReflectionMethod(static::class, 'getExpectedObject');
        $type = $method->getReturnType();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            /** @var class-string */
            return $type->getName();
        }

        throw new \RuntimeException('Cannot infer target type: please override getTargetType in ' . static::class);
    }

    protected static function fixture(): string
    {
        $path = __DIR__ . '/fixtures/' . static::getFixturePath();
        $contents = file_get_contents($path);

        if ($contents === false || trim($contents) === '') {
            self::fail('No fixture found at ' . $path);
        }

        return trim($contents);
    }

    protected static function serializer(): SerializerInterface
    {
        return SerializerFactory::pretty();
    }

    #[Test]
    public function itSerializesToTheRecordedWireFormat(): void
    {
        self::assertJsonStringEqualsJsonString(
            self::fixture(),
            self::serializer()->serialize(static::getExpectedObject()),
        );
    }

    #[Test]
    public function itDeserializesFromTheRecordedWireFormat(): void
    {
        self::assertEquals(
            static::getExpectedObject(),
            self::serializer()->deserialize(self::fixture(), static::getTargetType()),
        );
    }

    #[Test]
    public function itRoundTripsWithoutDrift(): void
    {
        $serializer = self::serializer();
        $type = static::getTargetType();

        $once = $serializer->deserialize(self::fixture(), $type);
        $json = $serializer->serialize($once);
        $twice = $serializer->deserialize($json, $type);

        self::assertEquals($once, $twice, 'Deserialize -> serialize -> deserialize is not stable.');
        self::assertJsonStringEqualsJsonString($json, $serializer->serialize($twice));
    }
}
