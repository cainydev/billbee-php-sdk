<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI;

use BillbeeDe\BillbeeAPI\Billbee;
use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Endpoint\CloudStorageEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\CustomersEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\EventsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\InvoiceEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\LayoutsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\OrdersEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProductCustomFieldsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProductsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ProvisioningEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\SearchEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\ShipmentsEndpoint;
use BillbeeDe\BillbeeAPI\Endpoint\WebHooksEndpoint;
use BillbeeDe\BillbeeAPI\Exception\ConfigurationException;
use BillbeeDe\BillbeeAPI\Webhook\WebhookVerifier;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BillbeeTest extends TestCase
{
    private function billbee(?string $webhookSecret = null): Billbee
    {
        $factory = new Psr17Factory();

        return new Billbee(
            new Config('user', 'pass', 'key', webhookSecret: $webhookSecret),
            new MockClient(),
            $factory,
            $factory,
        );
    }

    /**
     * @return list<array{string, class-string}>
     */
    public static function endpoints(): array
    {
        return [
            ['products', ProductsEndpoint::class],
            ['orders', OrdersEndpoint::class],
            ['events', EventsEndpoint::class],
            ['invoices', InvoiceEndpoint::class],
            ['shipments', ShipmentsEndpoint::class],
            ['productCustomFields', ProductCustomFieldsEndpoint::class],
            ['webHooks', WebHooksEndpoint::class],
            ['customers', CustomersEndpoint::class],
            ['cloudStorages', CloudStorageEndpoint::class],
            ['layouts', LayoutsEndpoint::class],
            ['search', SearchEndpoint::class],
            ['provisioning', ProvisioningEndpoint::class],
        ];
    }

    /**
     * @param class-string $expected
     */
    #[Test]
    #[DataProvider('endpoints')]
    public function itExposesEveryEndpoint(string $accessor, string $expected): void
    {
        $billbee = $this->billbee();

        $endpoint = $billbee->{$accessor}();

        self::assertInstanceOf($expected, $endpoint);
        // Endpoints are stateless singletons, not fresh instances per call.
        self::assertSame($endpoint, $billbee->{$accessor}());
    }

    #[Test]
    public function makeBuildsAConfiguredClient(): void
    {
        $billbee = Billbee::make('user', 'pass', 'key');

        self::assertSame('user', $billbee->config()->username);
        self::assertSame('key', $billbee->config()->apiKey);
    }

    #[Test]
    public function webhookVerifierUsesTheConfiguredSecret(): void
    {
        $verifier = $this->billbee('s3cret')->webhookVerifier();

        self::assertInstanceOf(WebhookVerifier::class, $verifier);

        $payload = '{"hello":"world"}';
        self::assertTrue($verifier->isValid($payload, hash_hmac('sha256', $payload, 's3cret')));
    }

    #[Test]
    public function webhookVerifierRequiresASecret(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('webhook secret');

        $this->billbee()->webhookVerifier();
    }
}
