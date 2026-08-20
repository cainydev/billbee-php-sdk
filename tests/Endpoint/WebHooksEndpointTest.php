<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\WebHooksEndpoint;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Exception\NotFoundException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\WebHook;
use BillbeeDe\BillbeeAPI\Model\WebHookFilter;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WebHooksEndpointTest extends TestCase
{
    private FakeTransport $transport;

    private WebHooksEndpoint $endpoint;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->endpoint = new WebHooksEndpoint(new ApiClient($this->transport, SerializerFactory::default()));
    }

    #[Test]
    public function iteratingAcceptsABareArray(): void
    {
        $this->transport->push('[{"Id":"a"},{"Id":"b"}]');

        $webHooks = iterator_to_array($this->endpoint, false);

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('webhooks', $request->path);
        self::assertCount(2, $webHooks);
    }

    #[Test]
    public function anUnpagedBodyEndsTheWalkAfterOneRequest(): void
    {
        $this->transport->push('[{"Id":"a"}]');

        iterator_to_array($this->endpoint, false);

        self::assertSame(1, $this->transport->requestCount());
    }

    #[Test]
    public function pageStillExposesTheEnvelope(): void
    {
        $this->transport->push('[{"Id":"a"},{"Id":"b"}]');

        $response = $this->endpoint->page();

        self::assertCount(2, $response);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function find(): void
    {
        $this->transport->push('{"Id":"abc"}');

        $webHook = $this->endpoint->find('abc');

        self::assertSame('webhooks/abc', $this->transport->lastRequest()->path);
        self::assertInstanceOf(WebHook::class, $webHook);
        self::assertSame('abc', $webHook->id);
    }

    #[Test]
    public function findThrowsOnA404(): void
    {
        $this->transport->pushNotFound();

        $this->expectException(NotFoundException::class);

        $this->endpoint->find('nope');
    }

    #[Test]
    public function findOrNullReturnsNullOnA404(): void
    {
        $this->transport->pushNotFound();

        self::assertNull($this->endpoint->findOrNull('nope'));
    }

    #[Test]
    public function filters(): void
    {
        $this->transport->push('[{"Name":"order.created"},{"Name":"order.shipped"}]');

        $filters = $this->endpoint->filters();

        self::assertSame('webhooks/filters', $this->transport->lastRequest()->path);
        self::assertCount(2, $filters);
    }

    #[Test]
    public function createReturnsTheModel(): void
    {
        $this->transport->push('{"Id":"new"}');

        $webHook = $this->endpoint->create(new WebHook(webHookUri: 'https://example.test/hook'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('webhooks', $request->path);
        self::assertNotNull($request->body);
        self::assertSame('new', $webHook->id);
    }

    #[Test]
    public function update(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->update(new WebHook(id: 'abc'));

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('webhooks/abc', $request->path);
    }

    #[Test]
    public function updateRejectsAMissingId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->update(new WebHook());
    }

    #[Test]
    public function deleteAll(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->deleteAll();

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('webhooks', $request->path);
    }

    #[Test]
    public function deleteById(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->delete('abc');

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('webhooks/abc', $request->path);
    }

    #[Test]
    public function deleteByModel(): void
    {
        $this->transport->pushEnvelope(null);

        $this->endpoint->delete(new WebHook(id: 'xyz'));

        self::assertSame('webhooks/xyz', $this->transport->lastRequest()->path);
    }

    #[Test]
    public function deleteRejectsAModelWithoutAnId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->delete(new WebHook());
    }

    #[Test]
    public function deleteRejectsAnEmptyId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->delete('');
    }

    #[Test]
    public function deleteSurfacesApiErrors(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 5, errorMessage: 'nope');

        $this->expectException(ApiException::class);

        $this->endpoint->deleteAll();
    }
}
