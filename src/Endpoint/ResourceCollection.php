<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Endpoint;

use BillbeeDe\BillbeeAPI\Http\ApiClient;
use BillbeeDe\BillbeeAPI\Query\Query;
use BillbeeDe\BillbeeAPI\Response\BillbeeResponse;
use Countable;
use Generator;
use IteratorAggregate;

/**
 * A list endpoint, shaped like a collection.
 *
 * The headline property is laziness. Constructing one of these, and filtering
 * it with {@see self::where()}, performs ZERO HTTP requests. Nothing is
 * fetched until you iterate, call {@see self::page()}, {@see self::count()},
 * {@see self::first()} or {@see self::toArray()}.
 *
 *     foreach ($billbee->orders()->where($query) as $order) { ... }
 *
 * `foreach` transparently walks every page. Breaking out mid-iteration stops
 * the walk immediately; the next page is never requested.
 *
 * Instances are immutable: `where()` returns a new instance and leaves the
 * receiver untouched, so a base collection can be safely shared and specialised.
 *
 * @template T of object
 * @implements IteratorAggregate<int, T>
 */
abstract class ResourceCollection implements IteratorAggregate, Countable
{
    use UnwrapsModels;

    protected ?Query $query = null;

    public function __construct(
        protected readonly ApiClient $client,
    ) {
    }

    /**
     * The wire path this collection lists, e.g. `orders`.
     */
    abstract protected function path(): string;

    /**
     * The model every element is deserialized into.
     *
     * @return class-string<T>
     */
    abstract protected function model(): string;

    /**
     * The query used when the caller supplied none. Subclasses override this to
     * pick the specific builder their endpoint understands.
     */
    abstract protected function defaultQuery(): Query;

    /**
     * An immutable filtered view of this collection.
     *
     * Returns a NEW instance; the receiver is left exactly as it was. Issues no
     * request. `where(null)` is a no-op that returns an equivalent instance.
     */
    public function where(?Query $query): static
    {
        $clone = clone $this;
        $clone->query = $query;

        return $clone;
    }

    /**
     * The active query, or this collection's default when none was set.
     */
    public function query(): Query
    {
        return $this->query ?? $this->defaultQuery();
    }

    /**
     * Lazily walk every matching page, yielding one model at a time.
     *
     * The first request is deferred until the first `foreach` step, and each
     * subsequent page is fetched only when the previous one is exhausted, so
     * `break` never costs an extra round trip.
     *
     * @return Generator<int, T>
     */
    public function getIterator(): Generator
    {
        $query = $this->query();

        return $this->client->paginate(
            $this->path(),
            $this->model(),
            $query->toArray(),
            $query->getPageSize(),
        );
    }

    /**
     * A single page, with the paging metadata attached.
     *
     * The one place `BillbeeResponse` still surfaces in the public API: use it
     * when the `Paging` block itself is what you are after.
     *
     * @return BillbeeResponse<T>
     */
    public function page(): BillbeeResponse
    {
        return $this->client->getList($this->path(), $this->model(), $this->query()->toArray());
    }

    /**
     * The total number of matching rows, read from the API's `Paging` block.
     *
     * Costs exactly one request for a single row, never a full traversal.
     * Falls back to the returned row count when the endpoint omits paging, and
     * is clamped to zero as Countable requires.
     */
    public function count(): int
    {
        $response = $this->client->getList(
            $this->path(),
            $this->model(),
            [...$this->query()->toArray(), 'page' => 1, 'pageSize' => 1],
        );

        $paging = $response->paging;

        return max(0, $paging === null ? $response->count() : $paging->totalRows);
    }

    /**
     * The first matching model, or null when there is none.
     *
     * Fetches one page of size 1 rather than a full page.
     *
     * @return T|null
     */
    public function first(): ?object
    {
        $response = $this->client->getList(
            $this->path(),
            $this->model(),
            [...$this->query()->toArray(), 'page' => 1, 'pageSize' => 1],
        );

        /** @var T|null */
        return $response->first();
    }

    /**
     * Every matching model, eagerly.
     *
     * Beware the cost: this walks EVERY page and holds the whole result set in
     * memory. Prefer `foreach` unless you genuinely need an array.
     *
     * @return list<T>
     */
    public function toArray(): array
    {
        return iterator_to_array($this->getIterator(), false);
    }
}
