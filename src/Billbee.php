<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI;

use BillbeeDe\BillbeeAPI\Contract\SerializerInterface;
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
use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Http\Transport;
use BillbeeDe\BillbeeAPI\Serialization\SerializerFactory;
use BillbeeDe\BillbeeAPI\Webhook\WebhookVerifier;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The SDK entry point.
 *
 * Endpoints are built eagerly but perform no I/O until used: the collection-
 * shaped ones are lazy, and `where()` clones rather than mutates, so a single
 * shared instance per endpoint is safe. Accessors are plain getters.
 */
final class Billbee
{
    private readonly ApiClient $api;

    private readonly ProductsEndpoint $products;
    private readonly OrdersEndpoint $orders;
    private readonly EventsEndpoint $events;
    private readonly InvoiceEndpoint $invoices;
    private readonly ShipmentsEndpoint $shipments;
    private readonly ProductCustomFieldsEndpoint $productCustomFields;
    private readonly WebHooksEndpoint $webhooks;
    private readonly CustomersEndpoint $customers;
    private readonly CloudStorageEndpoint $cloudStorages;
    private readonly LayoutsEndpoint $layouts;
    private readonly SearchEndpoint $search;
    private readonly ProvisioningEndpoint $provisioning;

    public function __construct(
        private readonly Config $config,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?SerializerInterface $serializer = null,
    ) {
        $transport = new Transport(
            $config,
            $httpClient ?? Psr18ClientDiscovery::find(),
            $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory(),
            $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory(),
        );

        $this->api = new ApiClient($transport, $serializer ?? SerializerFactory::default());

        $this->products = new ProductsEndpoint($this->api);
        $this->orders = new OrdersEndpoint($this->api);
        $this->events = new EventsEndpoint($this->api);
        $this->invoices = new InvoiceEndpoint($this->api);
        $this->shipments = new ShipmentsEndpoint($this->api);
        $this->productCustomFields = new ProductCustomFieldsEndpoint($this->api);
        $this->webhooks = new WebHooksEndpoint($this->api);
        $this->customers = new CustomersEndpoint($this->api);
        $this->cloudStorages = new CloudStorageEndpoint($this->api);
        $this->layouts = new LayoutsEndpoint($this->api);
        $this->search = new SearchEndpoint($this->api);
        $this->provisioning = new ProvisioningEndpoint($this->api);
    }

    public static function make(string $username, string $apiPassword, string $apiKey): self
    {
        return new self(new Config($username, $apiPassword, $apiKey));
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function products(): ProductsEndpoint
    {
        return $this->products;
    }

    public function orders(): OrdersEndpoint
    {
        return $this->orders;
    }

    public function events(): EventsEndpoint
    {
        return $this->events;
    }

    public function invoices(): InvoiceEndpoint
    {
        return $this->invoices;
    }

    public function shipments(): ShipmentsEndpoint
    {
        return $this->shipments;
    }

    public function productCustomFields(): ProductCustomFieldsEndpoint
    {
        return $this->productCustomFields;
    }

    public function webhooks(): WebHooksEndpoint
    {
        return $this->webhooks;
    }

    public function customers(): CustomersEndpoint
    {
        return $this->customers;
    }

    public function cloudStorages(): CloudStorageEndpoint
    {
        return $this->cloudStorages;
    }

    public function layouts(): LayoutsEndpoint
    {
        return $this->layouts;
    }

    public function search(): SearchEndpoint
    {
        return $this->search;
    }

    public function provisioning(): ProvisioningEndpoint
    {
        return $this->provisioning;
    }

    /**
     * @throws ConfigurationException when no webhookSecret is configured.
     */
    public function webhookVerifier(): WebhookVerifier
    {
        if ($this->config->webhookSecret === null) {
            throw new ConfigurationException(
                'No webhook secret configured. Pass webhookSecret to Config to verify webhook signatures.',
            );
        }

        return new WebhookVerifier($this->config->webhookSecret);
    }
}
