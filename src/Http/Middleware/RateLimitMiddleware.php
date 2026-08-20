<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http\Middleware;

use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use BillbeeDe\BillbeeAPI\Http\Sleeper;
use BillbeeDe\BillbeeAPI\Http\TokenBucket;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Proactively paces outbound requests so the server rarely has to answer 429.
 */
final readonly class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private TokenBucket $bucket,
        private Sleeper $sleeper,
    ) {
    }

    public function process(RequestInterface $request, callable $next): ResponseInterface
    {
        $wait = $this->bucket->acquire();

        if ($wait > 0.0) {
            $this->sleeper->sleep($wait);
        }

        return $next($request);
    }
}
