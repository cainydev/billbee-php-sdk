<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI;

use BillbeeDe\BillbeeAPI\Config;
use BillbeeDe\BillbeeAPI\Exception\ConfigurationException;
use BillbeeDe\BillbeeAPI\Http\RetryPolicy;
use BillbeeDe\BillbeeAPI\Http\TokenBucket;
use BillbeeDe\Tests\BillbeeAPI\Support\FakeClock;
use BillbeeDe\Tests\BillbeeAPI\Support\CollectingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(Config::class)]
final class ConfigTest extends TestCase
{
    private function config(): Config
    {
        return new Config('user', 'pass', 'key');
    }

    #[Test]
    public function itExposesTheDocumentedDefaults(): void
    {
        $config = $this->config();

        self::assertSame('https://api.billbee.io/api/v1/', $config->baseUrl);
        self::assertSame(30.0, $config->timeout);
        self::assertSame(50, $config->requestsPerMinute);
        self::assertFalse($config->logRequests);
        self::assertFalse($config->logResponseBodies);
        self::assertSame('cainy-billbee-php/4.0', $config->userAgent);
        self::assertInstanceOf(NullLogger::class, $config->logger);
        self::assertInstanceOf(RetryPolicy::class, $config->retryPolicy);
    }

    #[Test]
    public function withOverridesASingleField(): void
    {
        $config = $this->config();
        $updated = $config->with(logRequests: true);

        self::assertTrue($updated->logRequests);
        self::assertFalse($config->logRequests, 'the original must be untouched');
    }

    #[Test]
    public function withOverridesMultipleFieldsAtOnce(): void
    {
        $logger = new CollectingLogger();
        $policy = new RetryPolicy(maxAttempts: 7);

        $updated = $this->config()->with(
            timeout: 2.5,
            requestsPerMinute: null,
            logger: $logger,
            retryPolicy: $policy,
        );

        self::assertSame(2.5, $updated->timeout);
        self::assertNull($updated->requestsPerMinute);
        self::assertSame($logger, $updated->logger);
        self::assertSame($policy, $updated->retryPolicy);
    }

    #[Test]
    public function withLeavesUnrelatedFieldsIntact(): void
    {
        $updated = $this->config()->with(timeout: 1.0);

        self::assertSame('user', $updated->username);
        self::assertSame('pass', $updated->apiPassword);
        self::assertSame('key', $updated->apiKey);
        self::assertSame('https://api.billbee.io/api/v1/', $updated->baseUrl);
        self::assertSame(50, $updated->requestsPerMinute);
        self::assertSame('cainy-billbee-php/4.0', $updated->userAgent);
    }

    #[Test]
    public function withReturnsANewInstance(): void
    {
        $config = $this->config();

        self::assertNotSame($config, $config->with(timeout: 9.0));
    }

    #[Test]
    public function withNoArgumentsStillReturnsAnEquivalentCopy(): void
    {
        $config = $this->config();
        $copy = $config->with();

        self::assertNotSame($config, $copy);
        self::assertEquals($config, $copy);
    }

    #[Test]
    public function withRejectsAnUnknownOption(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Unknown config option: verifySSL');

        $this->config()->with(verifySSL: false);
    }

    #[Test]
    public function withRejectsAWronglyTypedOverride(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Config option "timeout" must be of type float, string given.');

        $this->config()->with(timeout: 'not-a-float');
    }

    #[Test]
    public function withAcceptsAnIntegerForAFloatField(): void
    {
        self::assertSame(5.0, $this->config()->with(timeout: 5)->timeout);
    }

    #[Test]
    public function itRejectsANonPositiveRequestsPerMinute(): void
    {
        $this->expectException(ConfigurationException::class);

        new Config('u', 'p', 'k', requestsPerMinute: 0);
    }

    #[Test]
    public function itRejectsANonPositiveTimeout(): void
    {
        $this->expectException(ConfigurationException::class);

        new Config('u', 'p', 'k', timeout: 0.0);
    }

    #[Test]
    public function nullRequestsPerMinuteIsAcceptedAndDisablesPacing(): void
    {
        self::assertNull((new Config('u', 'p', 'k', requestsPerMinute: null))->requestsPerMinute);
    }

    #[Test]
    public function theRemovedV3OptionsAreGone(): void
    {
        self::assertFalse(property_exists(Config::class, 'dateTimeClass'));
        self::assertFalse(property_exists(Config::class, 'verifySSL'));
    }

    #[Test]
    public function withCarriesARateLimiterAndRejectsTheWrongType(): void
    {
        $limiter = TokenBucket::perMinute(10, new FakeClock());
        $config = $this->config()->with(rateLimiter: $limiter);

        self::assertSame($limiter, $config->rateLimiter);
        self::assertSame($limiter, $config->with(timeout: 5.0)->rateLimiter);
        self::assertNull($this->config()->rateLimiter);

        $this->expectException(ConfigurationException::class);
        $this->config()->with(rateLimiter: 'redis');
    }
}
