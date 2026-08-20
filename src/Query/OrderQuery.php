<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

use BillbeeDe\BillbeeAPI\Type\ArticleSource;
use BillbeeDe\BillbeeAPI\Type\OrderState;
use DateTimeInterface;

/**
 * Covers every filter v3's OrdersEndpoint::getOrders() accepted.
 */
final class OrderQuery extends Query
{
    private ?DateTimeInterface $minOrderDate = null;

    private ?DateTimeInterface $maxOrderDate = null;

    /** @var list<int> */
    private array $shopIds = [];

    /** @var list<int> */
    private array $orderStateIds = [];

    /** @var list<string> */
    private array $tags = [];

    private ?int $minimumOrderId = null;

    private ?DateTimeInterface $modifiedAtMin = null;

    private ?DateTimeInterface $modifiedAtMax = null;

    private ArticleSource $articleTitleSource = ArticleSource::ORDER_POSITION;

    private bool $excludeTags = false;

    public function minOrderDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->minOrderDate = $date;

        return $clone;
    }

    public function maxOrderDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->maxOrderDate = $date;

        return $clone;
    }

    public function shopIds(int ...$shopIds): static
    {
        $clone = clone $this;
        $clone->shopIds = self::uniqueList(array_values($shopIds));

        return $clone;
    }

    public function orderStateIds(int ...$orderStateIds): static
    {
        $clone = clone $this;
        $clone->orderStateIds = self::uniqueList(array_values($orderStateIds));

        return $clone;
    }

    /**
     * Type-safe companion to {@see self::orderStateIds()}.
     */
    public function orderStates(OrderState ...$orderStates): static
    {
        return $this->orderStateIds(
            ...array_map(static fn (OrderState $state): int => $state->value, $orderStates),
        );
    }

    public function tags(string ...$tags): static
    {
        $clone = clone $this;
        $clone->tags = self::uniqueList(array_values($tags));

        return $clone;
    }

    public function minimumOrderId(?int $minimumOrderId): static
    {
        $clone = clone $this;
        $clone->minimumOrderId = $minimumOrderId;

        return $clone;
    }

    public function modifiedAtMin(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->modifiedAtMin = $date;

        return $clone;
    }

    public function modifiedAtMax(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->modifiedAtMax = $date;

        return $clone;
    }

    public function articleTitleSource(ArticleSource $source): static
    {
        $clone = clone $this;
        $clone->articleTitleSource = $source;

        return $clone;
    }

    public function excludeTags(bool $excludeTags = true): static
    {
        $clone = clone $this;
        $clone->excludeTags = $excludeTags;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return self::compact([
            ...$this->pagination(),
            'articleTitleSource' => $this->articleTitleSource->value,
            'minOrderDate' => self::date($this->minOrderDate),
            'maxOrderDate' => self::date($this->maxOrderDate),
            'shopId' => $this->shopIds,
            'orderStateId' => $this->orderStateIds,
            'tag' => $this->tags,
            // v3 named the wire param minimumBillBeeOrderId; keep it.
            'minimumBillBeeOrderId' => $this->minimumOrderId,
            'modifiedAtMin' => self::date($this->modifiedAtMin),
            'modifiedAtMax' => self::date($this->modifiedAtMax),
            'excludeTags' => $this->excludeTags ? 'true' : null,
        ]);
    }
}
