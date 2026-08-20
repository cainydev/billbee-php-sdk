<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Endpoint\WebHooksEndpoint;
use BillbeeDe\BillbeeAPI\Exception\ApiException;
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Model\WebHook;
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
    public function getWebHooksAcceptsABareArray(): void
    {
        // This endpoint answers without the usual envelope.
        $this->transport->push('[{"Id":"a"},{"Id":"b"}]');

        $response = $this->endpoint->getWebHooks();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('webhooks', $request->path);
        self::assertCount(2, $response);
        self::assertNotEmpty($response->all());
    }

    #[Test]
    public function getWebHook(): void
    {
        $this->transport->push('{"Id":"abc"}');

        $response = $this->endpoint->getWebHook('abc');

        self::assertSame('webhooks/abc', $this->transport->lastRequest()->path);
        self::assertInstanceOf(WebHook::class, $response->data);
        self::assertSame('abc', $response->data->id);
    }

    #[Test]
    public function getWebHookFilters(): void
    {
        $this->transport->push('[{"Name":"order.created"},{"Name":"order.shipped"}]');

        $response = $this->endpoint->getWebHookFilters();

        self::assertSame('webhooks/filters', $this->transport->lastRequest()->path);
        self::assertCount(2, $response);
    }

    #[Test]
    public function createWebHook(): void
    {
        $this->transport->push('{"Id":"new"}');

        $this->endpoint->createWebHook(new WebHook(webHookUri: 'https://example.test/hook'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('webhooks', $request->path);
        self::assertNotNull($request->body);
    }

    #[Test]
    public function updateWebHook(): void
    {
        $this->transport->pushEnvelope(null);

        self::assertTrue($this->endpoint->updateWebHook(new WebHook(id: 'abc')));

        $request = $this->transport->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('webhooks/abc', $request->path);
    }

    #[Test]
    public function updateWebHookRejectsAMissingId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->updateWebHook(new WebHook());
    }

    #[Test]
    public function deleteAllWebHooks(): void
    {
        $this->transport->pushEnvelope(null);

        self::assertTrue($this->endpoint->deleteAllWebHooks());

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('webhooks', $request->path);
    }

    #[Test]
    public function deleteWebHookById(): void
    {
        $this->transport->pushEnvelope(null);

        self::assertTrue($this->endpoint->deleteWebHookById('abc'));

        $request = $this->transport->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('webhooks/abc', $request->path);
    }

    #[Test]
    public function deleteWebHook(): void
    {
        $this->transport->pushEnvelope(null);

        self::assertTrue($this->endpoint->deleteWebHook(new WebHook(id: 'xyz')));

        self::assertSame('webhooks/xyz', $this->transport->lastRequest()->path);
    }

    #[Test]
    public function deleteWebHookRejectsAMissingId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->endpoint->deleteWebHook(new WebHook());
    }

    #[Test]
    public function deleteSurfacesApiErrors(): void
    {
        $this->transport->pushEnvelope(null, errorCode: 5, errorMessage: 'nope');

        $this->expectException(ApiException::class);

        $this->endpoint->deleteAllWebHooks();
    }
}
