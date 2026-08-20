<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Webhook;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Exception\WebhookSignatureException;
use JsonException;
use SensitiveParameter;

/**
 * Timing-safe verification of incoming Billbee webhook deliveries.
 *
 * The signature scheme is:
 *
 *     signature = HMAC-SHA256(rawRequestBody, webhookSecret)
 *
 * where `webhookSecret` is the `Secret` set on the webhook registration
 * (see {@see \BillbeeDe\BillbeeAPI\Model\WebHook::$secret}) and `rawRequestBody`
 * is the request body **exactly as received**, not re-encoded, pretty-printed or
 * normalised. Re-serialising the JSON before hashing changes the bytes and
 * causes both false rejections and signature-stripping bugs.
 *
 * The header value may be lower- or upper-case hex (64 characters) or standard
 * base64 (44 characters), each optionally prefixed with `sha256=`. Surrounding
 * whitespace is trimmed. Every other input is rejected outright rather than
 * coerced into a comparison that could accidentally succeed.
 *
 * ```php
 * $verifier = $billbee->webhookVerifier();
 *
 * try {
 *     $event = $verifier->parse($rawBody, $request->header('X-Billbee-Signature'));
 * } catch (WebhookSignatureException) {
 *     abort(401);
 * }
 * ```
 */
final readonly class WebhookVerifier
{
    private const string ALGORITHM = 'sha256';

    /** Length of a hex-encoded SHA-256 digest. */
    private const int HEX_LENGTH = 64;

    /** Length of a standard base64-encoded SHA-256 digest, including padding. */
    private const int BASE64_LENGTH = 44;

    private const string PREFIX = 'sha256=';

    /**
     * @param string $secret the webhook's shared secret; must not be empty
     *
     * @throws WebhookSignatureException if the secret is empty
     */
    public function __construct(
        #[SensitiveParameter]
        private string $secret,
    ) {
        if (trim($this->secret) === '') {
            throw new WebhookSignatureException(
                'The webhook secret must not be empty. A verifier without a secret would '
                . 'accept forged payloads. Configure Config::$webhookSecret.',
            );
        }
    }

    /**
     * Assert that $signature authenticates $payload.
     *
     * @param string $payload the RAW request body, byte-for-byte as received
     * @param string $signature the signature header value
     *
     * @throws WebhookSignatureException on any mismatch or malformed signature
     */
    public function verify(string $payload, string $signature): void
    {
        $candidate = $this->normalize($signature);

        if ($candidate === null) {
            throw new WebhookSignatureException(
                'The webhook signature is empty or malformed. Expected a hex or base64 '
                . 'encoded HMAC-SHA256 digest, optionally prefixed with "sha256=".',
            );
        }

        [$binary, $encoding] = $candidate;

        $expected = $this->expectedDigest($payload);

        // Must stay hash_equals: ==/=== short-circuits and leaks how many leading
        // bytes matched, which is enough to forge a signature byte by byte.
        if (!hash_equals($expected, $binary)) {
            throw new WebhookSignatureException(sprintf(
                'The webhook signature does not match the payload (%s-encoded digest). '
                . 'The payload may have been tampered with, or the configured secret is wrong.',
                $encoding,
            ));
        }
    }

    /**
     * Non-throwing form of {@see self::verify()}.
     *
     * Returns false for every failure mode (mismatch, empty header, malformed
     * header) and never throws, so it is safe to use directly in a guard.
     *
     * @param string $payload the RAW request body, byte-for-byte as received
     */
    public function isValid(string $payload, string $signature): bool
    {
        try {
            $this->verify($payload, $signature);

            return true;
        } catch (WebhookSignatureException) {
            return false;
        }
    }

    /**
     * Verify the signature, then decode the body.
     *
     * An unauthenticated body is never handed to the deserializer.
     *
     * @param string $payload the RAW request body, byte-for-byte as received
     *
     * @throws WebhookSignatureException if the signature is absent or invalid
     * @throws SerializationException if the verified body is not a JSON object
     */
    public function parse(string $payload, string $signature): WebhookEvent
    {
        $this->verify($payload, $signature);

        return WebhookEvent::fromArray($this->decode($payload));
    }

    /**
     * The raw binary HMAC of the payload under the configured secret.
     *
     * Hashes $payload verbatim: this is the one place that must never re-encode,
     * trim or normalise the body.
     */
    private function expectedDigest(string $payload): string
    {
        return hash_hmac(self::ALGORITHM, $payload, $this->secret, binary: true);
    }

    /**
     * Decode a signature header into raw digest bytes.
     *
     * @return array{string, string}|null the binary digest plus the encoding
     *         name for diagnostics, or null if the header is unusable
     */
    private function normalize(string $signature): ?array
    {
        $value = trim($signature);

        if ($value === '') {
            return null;
        }

        if (stripos($value, self::PREFIX) === 0) {
            $value = substr($value, strlen(self::PREFIX));
        }

        if ($value === '') {
            return null;
        }

        if (strlen($value) === self::HEX_LENGTH && ctype_xdigit($value)) {
            $binary = hex2bin($value);

            return $binary === false ? null : [$binary, 'hex'];
        }

        if (strlen($value) === self::BASE64_LENGTH) {
            $binary = base64_decode($value, true);

            if ($binary !== false && strlen($binary) === 32) {
                return [$binary, 'base64'];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     * @throws SerializationException
     */
    private function decode(string $payload): array
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new SerializationException(
                'Failed to decode the webhook payload as JSON: ' . $e->getMessage(),
                responseBody: $payload,
                previous: $e,
            );
        }

        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new SerializationException(
                'Expected the webhook payload to be a JSON object.',
                responseBody: $payload,
            );
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
