<?php

declare(strict_types=1);

namespace BillbeeDe\Tests\BillbeeAPI\Http;

use BillbeeDe\BillbeeAPI\Contract\MiddlewareInterface;
use BillbeeDe\BillbeeAPI\Http\MiddlewareStack;
use BillbeeDe\Tests\BillbeeAPI\Support\CallLog;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(MiddlewareStack::class)]
final class MiddlewareStackTest extends TestCase
{
    private function recorder(string $name, CallLog $log): MiddlewareInterface
    {
        return new class ($name, $log) implements MiddlewareInterface {
            public function __construct(
                private string $name,
                private CallLog $log,
            ) {
            }

            public function process(RequestInterface $request, callable $next): ResponseInterface
            {
                $this->log->record("{$this->name}:before");
                $response = $next($request->withHeader('X-Trace', $this->name));
                $this->log->record("{$this->name}:after");

                return $response;
            }
        };
    }

    #[Test]
    public function anEmptyStackJustCallsTheHandler(): void
    {
        $stack = new MiddlewareStack();

        $response = $stack->dispatch(
            new Request('GET', 'https://example.test'),
            static fn (): ResponseInterface => new Response(204),
        );

        self::assertSame(204, $response->getStatusCode());
    }

    #[Test]
    public function theFirstMiddlewareIsOutermost(): void
    {
        $log = new CallLog();
        $stack = MiddlewareStack::fromArray([
            $this->recorder('a', $log),
            $this->recorder('b', $log),
            $this->recorder('c', $log),
        ]);

        $stack->dispatch(
            new Request('GET', 'https://example.test'),
            static fn (): ResponseInterface => new Response(200),
        );

        self::assertSame(
            ['a:before', 'b:before', 'c:before', 'c:after', 'b:after', 'a:after'],
            $log->entries(),
        );
    }

    #[Test]
    public function requestMutationsReachTheHandler(): void
    {
        $log = new CallLog();
        $stack = MiddlewareStack::fromArray([$this->recorder('a', $log), $this->recorder('b', $log)]);

        $seen = null;
        $stack->dispatch(
            new Request('GET', 'https://example.test'),
            static function (RequestInterface $r) use (&$seen): ResponseInterface {
                $seen = $r;

                return new Response(200);
            },
        );

        self::assertInstanceOf(RequestInterface::class, $seen);
        self::assertSame('b', $seen->getHeaderLine('X-Trace'), 'innermost mutation wins');
    }

    #[Test]
    public function withReturnsANewStackAndLeavesTheOriginalIntact(): void
    {
        $log = new CallLog();
        $original = MiddlewareStack::fromArray([$this->recorder('a', $log)]);
        $extended = $original->with($this->recorder('b', $log));

        self::assertNotSame($original, $extended);

        $original->dispatch(
            new Request('GET', 'https://example.test'),
            static fn (): ResponseInterface => new Response(200),
        );

        self::assertSame(['a:before', 'a:after'], $log->entries());
    }

    #[Test]
    public function resolveProducesAReusableHandler(): void
    {
        $log = new CallLog();
        $stack = MiddlewareStack::fromArray([$this->recorder('a', $log)]);

        $handler = $stack->resolve(static fn (): ResponseInterface => new Response(200));

        $handler(new Request('GET', 'https://example.test'));
        $handler(new Request('GET', 'https://example.test'));

        self::assertSame(['a:before', 'a:after', 'a:before', 'a:after'], $log->entries());
    }
}
