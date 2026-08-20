<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http\Middleware;

use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class UserAgentMiddleware implements MiddlewareInterface
{
    public function __construct(
        private string $userAgent,
    ) {
    }

    public function process(RequestInterface $request, callable $next): ResponseInterface
    {
        return $next($request->withHeader('User-Agent', $this->userAgent));
    }
}
