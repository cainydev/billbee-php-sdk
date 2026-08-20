<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Composes middleware around a terminal handler. The first middleware in the
 * list is the OUTERMOST — it sees the request first and the response last.
 */
final readonly class MiddlewareStack
{
    /** @var list<MiddlewareInterface> */
    private array $middleware;

    public function __construct(MiddlewareInterface ...$middleware)
    {
        $this->middleware = array_values($middleware);
    }

    /**
     * @param list<MiddlewareInterface> $middleware
     */
    public static function fromArray(array $middleware): self
    {
        return new self(...$middleware);
    }

    public function with(MiddlewareInterface $middleware): self
    {
        return new self(...[...$this->middleware, $middleware]);
    }

    /**
     * @param callable(RequestInterface): ResponseInterface $handler
     * @return callable(RequestInterface): ResponseInterface
     */
    public function resolve(callable $handler): callable
    {
        // Fold right-to-left so index 0 ends up outermost.
        foreach (array_reverse($this->middleware) as $middleware) {
            $next = $handler;
            $handler = static fn (RequestInterface $request): ResponseInterface
                => $middleware->process($request, $next);
        }

        return $handler;
    }

    /**
     * @param callable(RequestInterface): ResponseInterface $handler
     */
    public function dispatch(RequestInterface $request, callable $handler): ResponseInterface
    {
        return ($this->resolve($handler))($request);
    }
}
