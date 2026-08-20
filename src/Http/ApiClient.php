<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Contract\SerializerInterface;
use BillbeeDe\BillbeeAPI\Contract\TransportInterface;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Exception\SerializationException;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use BillbeeDe\BillbeeAPI\Response\Paging;
use BillbeeDe\BillbeeAPI\Serialization\Serializer;
use Generator;
use Psr\Http\Message\ResponseInterface;

/**
 * The internal seam between endpoints and the wire.
 *
 * Everything Billbee-envelope-shaped lives here: endpoints hand over a path, a
 * model class and a query, and get back a BillbeeResponse. They never see raw
 * JSON, an `ErrorCode`, or a `Paging` block.
 */
final readonly class ApiClient
{
    /** Billbee rejects page sizes above this. */
    public const int MAX_PAGE_SIZE = 250;

    public function __construct(
        private TransportInterface $transport,
        private SerializerInterface $serializer,
    ) {
    }

    /**
     * A single object payload.
     *
     * @template T of object
     * @param class-string<T> $type
     * @param array<string, mixed> $query
     * @return BillbeeResponse<T>
     */
    public function get(string $path, string $type, array $query = []): BillbeeResponse
    {
        return $this->sendTyped(new Request('GET', $path, $query), $type, list: false);
    }

    /**
     * A list payload — `Data` is expected to be a JSON array.
     *
     * @template T of object
     * @param class-string<T> $type
     * @param array<string, mixed> $query
     * @return BillbeeResponse<T>
     */
    public function getList(string $path, string $type, array $query = []): BillbeeResponse
    {
        return $this->sendTyped(new Request('GET', $path, $query), $type, list: true);
    }

    /**
     * A `Data` block that is a plain list of strings rather than of models —
     * used by the `PatchableFields` endpoints.
     *
     * @param array<string, mixed> $query
     * @return BillbeeResponse<string>
     */
    public function getStringList(string $path, array $query = []): BillbeeResponse
    {
        $response = $this->transport->send(new Request('GET', $path, $query));
        $body = self::readBody($response);

        if (trim($body) === '') {
            throw new SerializationException(
                'The Billbee API returned an empty body where a list of strings was expected.',
                statusCode: $response->getStatusCode(),
                responseBody: $body,
            );
        }

        $envelope = $this->decode($body, $response);
        $this->assertNoApiError($envelope, $response, $body);

        $data = $envelope['Data'] ?? null;
        $strings = [];

        if (is_array($data)) {
            foreach ($data as $item) {
                if (!is_string($item)) {
                    throw new SerializationException(
                        sprintf('Expected "Data" to contain only strings, got %s.', get_debug_type($item)),
                        responseBody: $body,
                    );
                }

                $strings[] = $item;
            }
        }

        /** @var BillbeeResponse<string> */
        return new BillbeeResponse($strings, self::parsePaging($envelope['Paging'] ?? null));
    }

    /**
     * @template T of object
     * @param class-string<T>|null $type
     * @param array<string, mixed> $query
     * @return ($type is null ? BillbeeResponse<null> : BillbeeResponse<T>)
     */
    public function post(string $path, ?string $type = null, mixed $body = null, array $query = []): BillbeeResponse
    {
        $request = new Request('POST', $path, $query, $this->encodeBody($body));

        return $type === null
            ? $this->sendUntyped($request)
            : $this->sendTyped($request, $type, list: false);
    }

    /**
     * @template T of object
     * @param class-string<T>|null $type
     * @param array<string, mixed> $query
     * @return ($type is null ? BillbeeResponse<null> : BillbeeResponse<T>)
     */
    public function postList(string $path, ?string $type = null, mixed $body = null, array $query = []): BillbeeResponse
    {
        $request = new Request('POST', $path, $query, $this->encodeBody($body));

        return $type === null
            ? $this->sendUntyped($request)
            : $this->sendTyped($request, $type, list: true);
    }

    /**
     * @template T of object
     * @param class-string<T>|null $type
     * @param array<string, mixed> $query
     * @return ($type is null ? BillbeeResponse<null> : BillbeeResponse<T>)
     */
    public function put(string $path, ?string $type = null, mixed $body = null, array $query = []): BillbeeResponse
    {
        $request = new Request('PUT', $path, $query, $this->encodeBody($body));

        return $type === null
            ? $this->sendUntyped($request)
            : $this->sendTyped($request, $type, list: false);
    }

    /**
     * @template T of object
     * @param class-string<T>|null $type
     * @param array<string, mixed> $query
     * @return ($type is null ? BillbeeResponse<null> : BillbeeResponse<T>)
     */
    public function patch(string $path, ?string $type = null, mixed $body = null, array $query = []): BillbeeResponse
    {
        $request = new Request('PATCH', $path, $query, $this->encodeBody($body));

        return $type === null
            ? $this->sendUntyped($request)
            : $this->sendTyped($request, $type, list: false);
    }

    /**
     * @template T of object
     * @param class-string<T>|null $type
     * @param array<string, mixed> $query
     * @return ($type is null ? BillbeeResponse<null> : BillbeeResponse<T>)
     */
    public function delete(string $path, ?string $type = null, array $query = []): BillbeeResponse
    {
        $request = new Request('DELETE', $path, $query);

        return $type === null
            ? $this->sendUntyped($request)
            : $this->sendTyped($request, $type, list: false);
    }

    /**
     * For the handful of endpoints (currently `search`) whose payload lives on
     * the envelope itself rather than under `Data`. The envelope's error fields
     * are still honoured; the whole object is then denormalized into $type.
     *
     * @template T of object
     * @param class-string<T> $type
     * @param array<string, mixed> $query
     * @return BillbeeResponse<T>
     */
    public function postEnvelope(string $path, string $type, mixed $body = null, array $query = []): BillbeeResponse
    {
        $response = $this->transport->send(new Request('POST', $path, $query, $this->encodeBody($body)));
        $rawBody = self::readBody($response);

        if (trim($rawBody) === '') {
            throw new SerializationException(
                sprintf('The Billbee API returned an empty body where a %s was expected.', $type),
                statusCode: $response->getStatusCode(),
                responseBody: $rawBody,
            );
        }

        $envelope = $this->decode($rawBody, $response);
        $this->assertNoApiError($envelope, $response, $rawBody);

        $payload = $envelope;
        unset($payload['ErrorCode'], $payload['ErrorMessage'], $payload['Paging']);

        /** @var BillbeeResponse<T> */
        return new BillbeeResponse(
            $this->denormalize($payload, $type, $rawBody),
            self::parsePaging($envelope['Paging'] ?? null),
        );
    }

    /**
     * Lazily walk every page of a list endpoint, yielding models one at a time.
     *
     * Stops as soon as a page reports no successor, comes back empty, or omits
     * paging altogether — so a missing/zeroed `Paging` block degrades to a
     * single request instead of looping forever.
     *
     * @template T of object
     * @param class-string<T> $type
     * @param array<string, mixed> $query
     * @return Generator<int, T>
     */
    public function paginate(string $path, string $type, array $query = [], int $pageSize = self::MAX_PAGE_SIZE): Generator
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, $pageSize));
        $page = max(1, self::intOrNull($query['page'] ?? null) ?? 1);

        do {
            $response = $this->getList($path, $type, [...$query, 'page' => $page, 'pageSize' => $pageSize]);

            foreach ($response->all() as $item) {
                yield $item;
            }

            $paging = $response->paging;

            // No paging block, or an exhausted one, ends the walk. So does an
            // empty page, which guards against a server that keeps reporting
            // more pages than it can actually serve.
            if ($paging === null || $response->isEmpty()) {
                return;
            }

            $next = $paging->nextPage();

            if ($next === null || $next <= $page) {
                return;
            }

            $page = $next;
        } while (true);
    }

    /**
     * "Just assert success" — the payload is discarded, but an envelope error
     * must still raise. Only a body that is absent or unparseable is tolerated,
     * since many write endpoints answer with an empty body on success.
     *
     * @return BillbeeResponse<null>
     */
    private function sendUntyped(Request $request): BillbeeResponse
    {
        $response = $this->transport->send($request);
        $body = self::readBody($response);

        if (trim($body) !== '') {
            $envelope = json_decode($body, true);

            if (is_array($envelope) && !array_is_list($envelope)) {
                /** @var array<string, mixed> $envelope */
                $this->assertNoApiError($envelope, $response, $body);
            }
        }

        return new BillbeeResponse(null, null);
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return BillbeeResponse<T>
     */
    private function sendTyped(Request $request, string $type, bool $list): BillbeeResponse
    {
        $response = $this->transport->send($request);
        $body = self::readBody($response);

        if (trim($body) === '') {
            throw new SerializationException(
                sprintf('The Billbee API returned an empty body where a %s was expected.', $type),
                statusCode: $response->getStatusCode(),
                responseBody: $body,
            );
        }

        $envelope = $this->decode($body, $response);
        $this->assertNoApiError($envelope, $response, $body);

        /** @var T|list<T> $data A single-object endpoint may legitimately answer Data: null. */
        $data = $this->denormalizeData($envelope['Data'] ?? null, $type, $list, $body);

        return new BillbeeResponse($data, self::parsePaging($envelope['Paging'] ?? null));
    }

    /**
     * Billbee is inconsistent about the envelope: list endpoints that return
     * bare JSON arrays (`shipment/shippingproviders`, `webhooks`) get wrapped
     * here so callers see one uniform shape.
     *
     * @return array<string, mixed>
     */
    private function decode(string $body, ResponseInterface $response): array
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SerializationException(
                'Failed to decode the Billbee response as JSON: ' . $e->getMessage(),
                statusCode: $response->getStatusCode(),
                responseBody: $body,
                previous: $e,
            );
        }

        if (!is_array($decoded)) {
            throw new SerializationException(
                sprintf('Expected a JSON object or array from the Billbee API, got %s.', get_debug_type($decoded)),
                statusCode: $response->getStatusCode(),
                responseBody: $body,
            );
        }

        // A bare array is the payload itself, not an envelope.
        if (array_is_list($decoded)) {
            return ['Data' => $decoded];
        }

        // An un-enveloped single object (e.g. GET webhooks/{id}) — detect by the
        // absence of every envelope key rather than by endpoint.
        if (!array_key_exists('Data', $decoded)
            && !array_key_exists('ErrorCode', $decoded)
            && !array_key_exists('Paging', $decoded)
        ) {
            return ['Data' => $decoded];
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * The headline v4 behaviour change: a non-zero `ErrorCode` is an exception,
     * not a field the caller is trusted to remember to check.
     *
     * @param array<string, mixed> $envelope
     */
    private function assertNoApiError(array $envelope, ResponseInterface $response, string $body): void
    {
        $errorCode = self::intOrNull($envelope['ErrorCode'] ?? null);

        if ($errorCode === null || $errorCode === 0) {
            return;
        }

        $errorMessage = $envelope['ErrorMessage'] ?? null;
        $errorMessage = is_string($errorMessage) && $errorMessage !== '' ? $errorMessage : null;

        throw new ApiException(
            $errorMessage ?? sprintf('The Billbee API reported error code %d.', $errorCode),
            $errorCode,
            $errorMessage,
            $response->getStatusCode(),
            self::requestId($response),
            $body,
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T|list<T>|null
     */
    private function denormalizeData(mixed $data, string $type, bool $list, string $body): mixed
    {
        if ($data === null) {
            return $list ? [] : null;
        }

        if (!$list) {
            /** @var T */
            return $this->denormalize($data, $type, $body);
        }

        if (!is_array($data) || !array_is_list($data)) {
            throw new SerializationException(
                sprintf('Expected the "Data" field to be a JSON array of %s, got %s.', $type, get_debug_type($data)),
                responseBody: $body,
            );
        }

        $result = [];

        foreach ($data as $item) {
            $result[] = $this->denormalize($item, $type, $body);
        }

        return $result;
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function denormalize(mixed $data, string $type, string $body): mixed
    {
        // The concrete Serializer can denormalize an already-decoded value,
        // which avoids re-encoding each element back to JSON just to parse it.
        if ($this->serializer instanceof Serializer) {
            return $this->serializer->denormalize($data, $type);
        }

        try {
            $json = json_encode($data, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SerializationException(
                'Failed to re-encode the payload for deserialization: ' . $e->getMessage(),
                responseBody: $body,
                previous: $e,
            );
        }

        return $this->serializer->deserialize($json, $type);
    }

    private function encodeBody(mixed $body): ?string
    {
        if ($body === null) {
            return null;
        }

        // Endpoints that hand over a pre-encoded payload (or a raw patch array
        // that must not be run through the model name converter) pass a string.
        if (is_string($body)) {
            return $body;
        }

        return $this->serializer->serialize($body);
    }

    private static function parsePaging(mixed $paging): ?Paging
    {
        if (!is_array($paging)) {
            return null;
        }

        return new Paging(
            page: self::intOrNull($paging['Page'] ?? null) ?? 1,
            totalPages: self::intOrNull($paging['TotalPages'] ?? null) ?? 0,
            totalRows: self::intOrNull($paging['TotalRows'] ?? null) ?? 0,
            pageSize: self::intOrNull($paging['PageSize'] ?? null) ?? 0,
        );
    }

    private static function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '' && ctype_digit(ltrim($value, '-'))) {
            return (int) $value;
        }

        return null;
    }

    private static function requestId(ResponseInterface $response): ?string
    {
        foreach (['X-Request-Id', 'X-Correlation-Id'] as $header) {
            $value = $response->getHeaderLine($header);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private static function readBody(ResponseInterface $response): string
    {
        $stream = $response->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return $stream->getContents();
    }
}
