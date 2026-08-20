<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Response;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * The single response type returned by every endpoint.
 *
 * Replaces the v3 `Get*Response` / `Create*Response` family: the envelope's
 * error fields are consumed by ApiClient (which throws) so what survives here is
 * just the payload plus optional paging.
 *
 * @template T
 * @implements IteratorAggregate<int, T>
 */
final readonly class BillbeeResponse implements IteratorAggregate, Countable, JsonSerializable
{
    /**
     * @param T|list<T> $data
     */
    public function __construct(
        public mixed $data,
        public ?Paging $paging = null,
    ) {
    }

    /**
     * The first element for a list payload, or the payload itself otherwise.
     *
     * @return T|null
     */
    public function first(): mixed
    {
        if (!is_array($this->data)) {
            /** @var T|null */
            return $this->data;
        }

        /** @var list<T> $list */
        $list = $this->data;

        return $list === [] ? null : $list[0];
    }

    /**
     * Always a list, so callers can foreach without checking the shape first.
     *
     * @return list<T>
     */
    public function all(): array
    {
        if ($this->data === null) {
            return [];
        }

        if (is_array($this->data) && array_is_list($this->data)) {
            /** @var list<T> */
            return $this->data;
        }

        /** @var list<T> */
        return [$this->data];
    }

    public function count(): int
    {
        return count($this->all());
    }

    public function isEmpty(): bool
    {
        return $this->all() === [];
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->all());
    }

    public function jsonSerialize(): mixed
    {
        return [
            'data' => $this->data,
            'paging' => $this->paging,
        ];
    }
}
