<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

use DateTimeInterface;

/**
 * Base for the fluent, immutable list-query builders.
 *
 * Every mutator clones first, so a query can be safely shared and specialised:
 *
 *     $base = (new OrderQuery())->pageSize(100);
 *     $shopA = $base->shopIds(1);
 *     $shopB = $base->shopIds(2);
 */
abstract class Query
{
    /** Billbee rejects page sizes above this. */
    public const int MAX_PAGE_SIZE = 250;

    protected int $page = 1;

    protected int $pageSize = 50;

    public function page(int $page): static
    {
        $clone = clone $this;
        $clone->page = max(1, $page);

        return $clone;
    }

    /**
     * Clamped to 1..250, because Billbee errors on anything larger.
     */
    public function pageSize(int $size): static
    {
        $clone = clone $this;
        $clone->pageSize = max(1, min(self::MAX_PAGE_SIZE, $size));

        return $clone;
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function getPageSize(): int
    {
        return $this->pageSize;
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * The page/pageSize pair every list endpoint shares.
     *
     * @return array<string, mixed>
     */
    final protected function pagination(): array
    {
        return [
            'page' => $this->page,
            'pageSize' => $this->pageSize,
        ];
    }

    /**
     * Drops nulls and empty arrays so they never reach the query string.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    final protected static function compact(array $values): array
    {
        return array_filter(
            $values,
            static fn (mixed $value): bool => $value !== null && $value !== [],
        );
    }

    final protected static function date(?DateTimeInterface $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }

    /**
     * De-duplicates and re-indexes so the emitted `key[]=` list is stable.
     *
     * @template TValue
     * @param list<TValue> $values
     * @return list<TValue>
     */
    final protected static function uniqueList(array $values): array
    {
        return array_values(array_unique($values, SORT_REGULAR));
    }
}
