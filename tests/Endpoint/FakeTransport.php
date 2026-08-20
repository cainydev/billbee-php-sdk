<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Contract\TransportInterface;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\Request;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Records the internal Requests an endpoint produces and replays canned
 * responses, so endpoint tests assert on path/verb/query without any network.
 */
final class FakeTransport implements TransportInterface
{
    /** @var list<Request> */
    private array $requests = [];

    /** @var list<ResponseInterface|Throwable> */
    private array $queued = [];

    private ?ResponseInterface $fallback = null;

    /**
     * Queue one response body. Bodies are replayed in FIFO order; once the
     * queue is empty the fallback (an empty success envelope) is used.
     */
    public function push(string $body, int $status = 200): self
    {
        $this->queued[] = new Response($status, ['Content-Type' => 'application/json'], $body);

        return $this;
    }

    /**
     * Queue a standard Billbee envelope around $data.
     *
     * @param array<string, mixed>|null $paging
     */
    public function pushEnvelope(mixed $data, ?array $paging = null, int $errorCode = 0, ?string $errorMessage = null): self
    {
        $envelope = ['ErrorCode' => $errorCode, 'ErrorMessage' => $errorMessage, 'Data' => $data];

        if ($paging !== null) {
            $envelope['Paging'] = $paging;
        }

        return $this->push(json_encode($envelope, JSON_THROW_ON_ERROR));
    }

    /**
     * Queue a paging envelope built from the conventional field names.
     *
     * @param list<mixed> $data
     */
    public function pushPage(array $data, int $page, int $totalPages, ?int $totalRows = null, int $pageSize = 250): self
    {
        return $this->pushEnvelope($data, [
            'Page' => $page,
            'TotalPages' => $totalPages,
            'TotalRows' => $totalRows ?? count($data),
            'PageSize' => $pageSize,
        ]);
    }

    /**
     * Queue an exception in place of a response, as a real Transport raises for
     * an error status.
     */
    public function pushError(Throwable $error): self
    {
        $this->queued[] = $error;

        return $this;
    }

    /**
     * Queue the NotFoundException a real Transport raises for a 404.
     */
    public function pushNotFound(): self
    {
        return $this->pushError(new NotFoundException('Not found.'));
    }

    public function send(Request $request): ResponseInterface
    {
        $this->requests[] = $request;

        if ($this->queued !== []) {
            $next = array_shift($this->queued);

            if ($next instanceof Throwable) {
                throw $next;
            }

            return $next;
        }

        return $this->fallback ??= new Response(
            200,
            ['Content-Type' => 'application/json'],
            '{"ErrorCode":0,"ErrorMessage":null,"Data":null}',
        );
    }

    /** @return list<Request> */
    public function requests(): array
    {
        return $this->requests;
    }

    public function lastRequest(): Request
    {
        if ($this->requests === []) {
            throw new \RuntimeException('No request was sent.');
        }

        return $this->requests[array_key_last($this->requests)];
    }

    public function requestCount(): int
    {
        return count($this->requests);
    }
}
