<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Serialization;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Model\Order;
use BillbeeDe\BillbeeAPI\Serialization\DateTimeNormalizer;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DateTimeNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function acceptedFormats(): iterable
    {
        yield 'ISO-8601 with offset' => ['2022-07-22T09:54:25+02:00', '2022-07-22T07:54:25+00:00'];
        yield 'ISO-8601 UTC Z' => ['2022-07-22T09:54:25Z', '2022-07-22T09:54:25+00:00'];
        yield 'ISO-8601 without zone' => ['2022-07-22T09:54:25', '2022-07-22T09:54:25+00:00'];
        yield 'ISO-8601 with millis' => ['2022-08-16T09:05:01.787Z', '2022-08-16T09:05:01+00:00'];
        yield 'ISO-8601 millis no zone' => ['2022-07-16T09:56:01.903', '2022-07-16T09:56:01+00:00'];
        yield 'SQL datetime' => ['2022-07-22 09:54:25', '2022-07-22T09:54:25+00:00'];
        yield 'SQL datetime with millis' => ['2022-07-22 09:54:25.500', '2022-07-22T09:54:25+00:00'];
        yield 'date only' => ['2022-07-22', '2022-07-22T00:00:00+00:00'];
        yield 'dotnet millis' => ['/Date(1658483665000)/', '2022-07-22T09:54:25+00:00'];
        yield 'dotnet with offset' => ['/Date(1658483665000+0200)/', '2022-07-22T11:54:25+02:00'];
        yield 'unix seconds string' => ['1658483665', '2022-07-22T09:54:25+00:00'];
        yield 'german date' => ['22.07.2022', '2022-07-22T00:00:00+00:00'];
    }

    #[Test]
    #[DataProvider('acceptedFormats')]
    public function itParsesEveryFormatBillbeeEmits(string $input, string $expected): void
    {
        $parsed = DateTimeNormalizer::parse($input);

        self::assertInstanceOf(DateTimeImmutable::class, $parsed);
        // Compare the absolute instant, so an equivalent offset still passes.
        self::assertSame(
            (new DateTimeImmutable($expected))->getTimestamp(),
            $parsed->getTimestamp(),
            sprintf('%s parsed to %s, expected %s.', $input, $parsed->format(DATE_ATOM), $expected),
        );
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function emptyValues(): iterable
    {
        yield 'null' => [null];
        yield 'empty string' => [''];
        yield 'whitespace only' => ['   '];
    }

    #[Test]
    #[DataProvider('emptyValues')]
    public function itTreatsEmptyValuesAsNull(mixed $value): void
    {
        self::assertNull(DateTimeNormalizer::parse($value));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function unparseableValues(): iterable
    {
        yield 'plain garbage' => ['not-a-date'];
        yield 'partial' => ['2022-13-45T99:99:99'];
        yield 'wrong shape' => ['22/07/2022 xx'];
        yield 'letters' => ['abcdef'];
    }

    #[Test]
    #[DataProvider('unparseableValues')]
    public function itThrowsOnAValuePresentButUnparseable(string $value): void
    {
        $this->expectException(SerializationException::class);
        $this->expectExceptionMessageMatches('/Unable to parse date value/');

        DateTimeNormalizer::parse($value);
    }

    #[Test]
    public function itNamesTheOffendingValueInTheMessage(): void
    {
        try {
            DateTimeNormalizer::parse('totally-bogus');
            self::fail('Expected a SerializationException.');
        } catch (SerializationException $e) {
            self::assertStringContainsString('totally-bogus', $e->getMessage());
        }
    }

    #[Test]
    public function anUnparseableDateInAPayloadThrowsRatherThanNulling(): void
    {
        $this->expectException(SerializationException::class);

        SerializerFactory::pretty()->deserialize(
            '{"BillBeeOrderId": 1, "CreatedAt": "definitely not a date"}',
            Order::class,
        );
    }

    #[Test]
    public function anEmptyDateStringInAPayloadBecomesNull(): void
    {
        $order = SerializerFactory::pretty()->deserialize(
            '{"BillBeeOrderId": 1, "CreatedAt": ""}',
            Order::class,
        );

        self::assertNull($order->createdAt);
    }

    #[Test]
    public function itSerializesAsAtomByDefault(): void
    {
        $json = SerializerFactory::pretty()->serialize(new Order(
            id: 1,
            createdAt: new DateTimeImmutable('2022-07-22T09:54:25+00:00'),
        ));

        self::assertStringContainsString('"CreatedAt": "2022-07-22T09:54:25+00:00"', $json);
    }

    #[Test]
    public function itAlwaysProducesImmutableDates(): void
    {
        $order = SerializerFactory::pretty()->deserialize(
            '{"BillBeeOrderId": 1, "CreatedAt": "2022-07-22T09:54:25Z"}',
            Order::class,
        );

        self::assertInstanceOf(DateTimeImmutable::class, $order->createdAt);
    }
}
