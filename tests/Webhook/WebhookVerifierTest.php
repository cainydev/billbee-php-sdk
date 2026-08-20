<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Webhook;

use BillbeeDe\BillbeeAPI\Exception\BillbeeException;
use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Exception\WebhookSignatureException;
use BillbeeDe\BillbeeAPI\Webhook\WebhookEvent;
use BillbeeDe\BillbeeAPI\Webhook\WebhookVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookVerifier::class)]
#[CoversClass(WebhookEvent::class)]
#[CoversClass(WebhookSignatureException::class)]
final class WebhookVerifierTest extends TestCase
{
    private const string SECRET = 'super-secret-webhook-key';

    private const string OTHER_SECRET = 'a-different-webhook-key';

    private const string PAYLOAD = '{"Id":"evt_123","Type":"order.created","CreatedAt":"2026-08-20T10:30:00+00:00","ShopId":42,"OrderId":9001}';

    private static function hexSignature(string $payload, string $secret = self::SECRET): string
    {
        return hash_hmac('sha256', $payload, $secret);
    }

    private static function base64Signature(string $payload, string $secret = self::SECRET): string
    {
        return base64_encode(hash_hmac('sha256', $payload, $secret, true));
    }

    // ---------------------------------------------------------------------
    // Happy path
    // ---------------------------------------------------------------------

    #[Test]
    public function itAcceptsAValidHexSignature(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);

        $verifier->verify(self::PAYLOAD, self::hexSignature(self::PAYLOAD));

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    #[DataProvider('validSignatureProvider')]
    public function itAcceptsEverySupportedSignatureEncoding(string $signature): void
    {
        self::assertTrue((new WebhookVerifier(self::SECRET))->isValid(self::PAYLOAD, $signature));
    }

    /** @return iterable<string, array{string}> */
    public static function validSignatureProvider(): iterable
    {
        $hex = self::hexSignature(self::PAYLOAD);
        $base64 = self::base64Signature(self::PAYLOAD);

        yield 'hex, no prefix' => [$hex];
        yield 'hex, sha256= prefix' => ['sha256=' . $hex];
        yield 'hex, upper case' => [strtoupper($hex)];
        yield 'hex, upper case with prefix' => ['sha256=' . strtoupper($hex)];
        yield 'hex, mixed-case prefix' => ['SHA256=' . $hex];
        yield 'hex, surrounding whitespace' => ["  {$hex}\n"];
        yield 'base64, no prefix' => [$base64];
        yield 'base64, sha256= prefix' => ['sha256=' . $base64];
    }

    #[Test]
    public function itVerifiesTheRawBodyWithoutNormalisingIt(): void
    {
        // Whitespace and key order are part of the signed bytes. A verifier
        // that re-encoded the JSON before hashing would break on this.
        $raw = "{\n    \"Id\" : \"evt_1\",\n    \"Type\":\"order.created\",\n"
            . "    \"CreatedAt\":\"2026-08-20T10:30:00+00:00\"\n}";

        $verifier = new WebhookVerifier(self::SECRET);

        self::assertTrue($verifier->isValid($raw, self::hexSignature($raw)));

        // The same document, semantically identical but different bytes, must
        // NOT validate against the original signature.
        $reencoded = json_encode(json_decode($raw, true), JSON_THROW_ON_ERROR);
        self::assertFalse($verifier->isValid($reencoded, self::hexSignature($raw)));
    }

    #[Test]
    public function itVerifiesAnEmptyBody(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);

        self::assertTrue($verifier->isValid('', self::hexSignature('')));
        self::assertFalse($verifier->isValid('', self::hexSignature('x')));
    }

    #[Test]
    public function itVerifiesABinarySafeBody(): void
    {
        $raw = "\x00\xff\x7f binary \xc3\xa4 body \n\r\t";

        self::assertTrue((new WebhookVerifier(self::SECRET))->isValid($raw, self::hexSignature($raw)));
    }

    // ---------------------------------------------------------------------
    // Rejection: wrong payload / signature / secret
    // ---------------------------------------------------------------------

    #[Test]
    public function itRejectsATamperedPayload(): void
    {
        $signature = self::hexSignature(self::PAYLOAD);
        $tampered = str_replace('"OrderId":9001', '"OrderId":9002', self::PAYLOAD);

        self::assertNotSame(self::PAYLOAD, $tampered, 'guard: the payload really changed');

        $this->expectException(WebhookSignatureException::class);

        (new WebhookVerifier(self::SECRET))->verify($tampered, $signature);
    }

    #[Test]
    public function itRejectsASingleFlippedByteInThePayload(): void
    {
        $signature = self::hexSignature(self::PAYLOAD);

        self::assertFalse(
            (new WebhookVerifier(self::SECRET))->isValid(self::PAYLOAD . ' ', $signature),
            'a single trailing space must invalidate the signature',
        );
    }

    #[Test]
    public function itRejectsATamperedSignature(): void
    {
        $signature = self::hexSignature(self::PAYLOAD);

        // Flip the last hex nibble — same length, same alphabet, wrong value.
        $last = substr($signature, -1);
        $tampered = substr($signature, 0, -1) . ($last === 'a' ? 'b' : 'a');

        self::assertNotSame($signature, $tampered, 'guard: the signature really changed');

        $this->expectException(WebhookSignatureException::class);

        (new WebhookVerifier(self::SECRET))->verify(self::PAYLOAD, $tampered);
    }

    #[Test]
    public function itRejectsASignatureMadeWithTheWrongSecret(): void
    {
        $signature = self::hexSignature(self::PAYLOAD, self::OTHER_SECRET);

        $this->expectException(WebhookSignatureException::class);

        (new WebhookVerifier(self::SECRET))->verify(self::PAYLOAD, $signature);
    }

    #[Test]
    public function itRejectsAValidSignatureForADifferentPayload(): void
    {
        $signature = self::hexSignature('{"Id":"evt_other"}');

        self::assertFalse((new WebhookVerifier(self::SECRET))->isValid(self::PAYLOAD, $signature));
    }

    // ---------------------------------------------------------------------
    // Rejection: empty / malformed signatures
    // ---------------------------------------------------------------------

    #[Test]
    #[DataProvider('malformedSignatureProvider')]
    public function itRejectsMalformedSignatures(string $signature): void
    {
        $verifier = new WebhookVerifier(self::SECRET);

        self::assertFalse($verifier->isValid(self::PAYLOAD, $signature));

        $this->expectException(WebhookSignatureException::class);
        $verifier->verify(self::PAYLOAD, $signature);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedSignatureProvider(): iterable
    {
        $hex = self::hexSignature(self::PAYLOAD);

        yield 'empty' => [''];
        yield 'whitespace only' => ["   \t\n"];
        yield 'prefix only' => ['sha256='];
        yield 'prefix only with whitespace' => ['  sha256=  '];
        yield 'too short' => [substr($hex, 0, 32)];
        yield 'too long' => [$hex . 'ab'];
        yield 'one char short' => [substr($hex, 0, 63)];
        yield 'one char long' => [$hex . 'a'];
        yield 'right length, non-hex' => [str_repeat('z', 64)];
        yield 'right length, punctuation' => [str_repeat('-', 64)];
        yield 'not a digest at all' => ['definitely-not-a-signature'];
        yield 'unknown algo prefix' => ['sha1=' . $hex];
        yield 'md5 length hex' => [str_repeat('a', 32)];
        yield 'base64 of wrong length' => [base64_encode('short')];
        yield 'base64 alphabet but wrong length' => [str_repeat('A', 43) . '='];
        yield 'double prefix' => ['sha256=sha256=' . $hex];
        yield 'json fragment' => ['{"signature":"' . $hex . '"}'];
    }

    #[Test]
    public function itRejectsAnEmptySignatureEvenForAnEmptyPayload(): void
    {
        self::assertFalse((new WebhookVerifier(self::SECRET))->isValid('', ''));
    }

    // ---------------------------------------------------------------------
    // Construction
    // ---------------------------------------------------------------------

    #[Test]
    #[DataProvider('emptySecretProvider')]
    public function itRejectsAnEmptySecretAtConstruction(string $secret): void
    {
        $this->expectException(WebhookSignatureException::class);
        $this->expectExceptionMessage('must not be empty');

        new WebhookVerifier($secret);
    }

    /** @return iterable<string, array{string}> */
    public static function emptySecretProvider(): iterable
    {
        yield 'empty string' => [''];
        yield 'spaces' => ['   '];
        yield 'tabs and newlines' => ["\t\n "];
    }

    /**
     * Timing-safety is not observable from behaviour: a `===` comparison passes
     * every functional test in this file. It can only be pinned at the source
     * level, so this test asserts the digest comparison actually goes through
     * hash_equals() and that no short-circuiting comparison operator is applied
     * to the digest variables.
     */
    #[Test]
    public function theDigestComparisonIsTimingSafe(): void
    {
        $source = file_get_contents(
            (string) (new \ReflectionClass(WebhookVerifier::class))->getFileName(),
        );
        self::assertIsString($source);

        // Strip comments/docblocks so prose about `===` cannot satisfy or break this.
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        self::assertMatchesRegularExpression(
            '/hash_equals\s*\(\s*\$expected\s*,\s*\$binary\s*\)/',
            $code,
            'the digest comparison must use hash_equals()',
        );

        self::assertDoesNotMatchRegularExpression(
            '/\$expected\s*(===|!==|==|!=)|(===|!==|==|!=)\s*\$expected/',
            $code,
            'the digest must never be compared with ==/=== — that comparison is not timing-safe',
        );
    }

    #[Test]
    public function theSignatureExceptionIsPartOfTheBillbeeHierarchy(): void
    {
        self::assertInstanceOf(BillbeeException::class, new WebhookSignatureException('boom'));
    }

    // ---------------------------------------------------------------------
    // isValid() contract
    // ---------------------------------------------------------------------

    #[Test]
    public function isValidReturnsBoolAndNeverThrows(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);

        $inputs = [
            self::hexSignature(self::PAYLOAD),
            'sha256=' . self::hexSignature(self::PAYLOAD),
            self::base64Signature(self::PAYLOAD),
            '',
            '   ',
            'sha256=',
            'garbage',
            str_repeat('z', 64),
            "\x00\x01\x02",
        ];

        $results = [];

        foreach ($inputs as $input) {
            // Any throw here fails the test — that is the contract under test.
            $results[$input] = $verifier->isValid(self::PAYLOAD, $input);
        }

        // Only the three well-formed signatures for this payload may pass.
        self::assertSame(
            [
                self::hexSignature(self::PAYLOAD) => true,
                'sha256=' . self::hexSignature(self::PAYLOAD) => true,
                self::base64Signature(self::PAYLOAD) => true,
                '' => false,
                '   ' => false,
                'sha256=' => false,
                'garbage' => false,
                str_repeat('z', 64) => false,
                "\x00\x01\x02" => false,
            ],
            $results,
        );
    }

    #[Test]
    public function isValidDoesNotThrowOnAnUnparseableBody(): void
    {
        // Signature verification is independent of the body being valid JSON.
        $raw = 'not json at all';

        self::assertTrue((new WebhookVerifier(self::SECRET))->isValid($raw, self::hexSignature($raw)));
    }

    // ---------------------------------------------------------------------
    // parse()
    // ---------------------------------------------------------------------

    #[Test]
    public function itParsesAVerifiedPayloadIntoAnEvent(): void
    {
        $event = (new WebhookVerifier(self::SECRET))
            ->parse(self::PAYLOAD, self::hexSignature(self::PAYLOAD));

        self::assertSame('evt_123', $event->id);
        self::assertSame('order.created', $event->type);
        self::assertSame('2026-08-20T10:30:00+00:00', $event->createdAt->format(DATE_ATOM));
        self::assertSame(42, $event->shopId);
        self::assertSame(9001, $event->orderId);
        self::assertSame('evt_123', $event->payload['Id']);
        self::assertArrayHasKey('CreatedAt', $event->payload, 'the full envelope is preserved');
    }

    #[Test]
    public function itParsesAPayloadWithoutOptionalFields(): void
    {
        $raw = '{"id":"evt_min","type":"order.updated","createdAt":"2026-01-02T03:04:05+00:00"}';

        $event = (new WebhookVerifier(self::SECRET))->parse($raw, self::hexSignature($raw));

        self::assertSame('evt_min', $event->id);
        self::assertSame('order.updated', $event->type);
        self::assertNull($event->shopId);
        self::assertNull($event->orderId);
    }

    #[Test]
    public function itParsesWithASha256PrefixedSignature(): void
    {
        $event = (new WebhookVerifier(self::SECRET))
            ->parse(self::PAYLOAD, 'sha256=' . self::hexSignature(self::PAYLOAD));

        self::assertSame('evt_123', $event->id);
    }

    #[Test]
    public function parseThrowsBeforeDecodingWhenTheSignatureIsInvalid(): void
    {
        // The body is deliberately un-decodable. If parse() decoded first, we
        // would see a SerializationException; the signature error proves the
        // verify-then-parse ordering.
        $garbage = 'this is not json {{{';

        try {
            (new WebhookVerifier(self::SECRET))->parse($garbage, self::hexSignature($garbage, self::OTHER_SECRET));
            self::fail('parse() must reject an unsigned payload');
        } catch (SerializationException) {
            self::fail('parse() decoded the payload before verifying its signature');
        } catch (WebhookSignatureException $e) {
            self::assertStringContainsString('does not match', $e->getMessage());
        }
    }

    #[Test]
    public function parseThrowsBeforeDecodingWhenTheSignatureIsMalformed(): void
    {
        $garbage = 'this is not json {{{';

        $this->expectException(WebhookSignatureException::class);

        (new WebhookVerifier(self::SECRET))->parse($garbage, 'not-a-signature');
    }

    #[Test]
    public function parseThrowsSerializationExceptionForAVerifiedButInvalidBody(): void
    {
        $raw = 'not json at all';

        $this->expectException(SerializationException::class);

        (new WebhookVerifier(self::SECRET))->parse($raw, self::hexSignature($raw));
    }

    #[Test]
    #[DataProvider('unusableBodyProvider')]
    public function parseRejectsAVerifiedBodyThatIsNotAUsableEvent(string $raw): void
    {
        $this->expectException(SerializationException::class);

        (new WebhookVerifier(self::SECRET))->parse($raw, self::hexSignature($raw));
    }

    /** @return iterable<string, array{string}> */
    public static function unusableBodyProvider(): iterable
    {
        yield 'json array, not an object' => ['[1,2,3]'];
        yield 'json scalar' => ['"just a string"'];
        yield 'missing id' => ['{"type":"order.created","createdAt":"2026-01-01T00:00:00+00:00"}'];
        yield 'missing type' => ['{"id":"evt_1","createdAt":"2026-01-01T00:00:00+00:00"}'];
        yield 'missing createdAt' => ['{"id":"evt_1","type":"order.created"}'];
        yield 'empty id' => ['{"id":"","type":"t","createdAt":"2026-01-01T00:00:00+00:00"}'];
        yield 'unparseable createdAt' => ['{"id":"e","type":"t","createdAt":"not-a-date"}'];
    }
}
