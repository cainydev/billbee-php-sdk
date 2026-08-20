<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

use DateTimeInterface;

final class InvoiceQuery extends Query
{
    private ?DateTimeInterface $minInvoiceDate = null;

    private ?DateTimeInterface $maxInvoiceDate = null;

    /** @var list<int> */
    private array $shopIds = [];

    /** @var list<int> */
    private array $orderStateIds = [];

    /** @var list<string> */
    private array $tags = [];

    private ?DateTimeInterface $minPayDate = null;

    private ?DateTimeInterface $maxPayDate = null;

    private bool $includePositions = false;

    public function minInvoiceDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->minInvoiceDate = $date;

        return $clone;
    }

    public function maxInvoiceDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->maxInvoiceDate = $date;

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

    public function tags(string ...$tags): static
    {
        $clone = clone $this;
        $clone->tags = self::uniqueList(array_values($tags));

        return $clone;
    }

    public function minPayDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->minPayDate = $date;

        return $clone;
    }

    public function maxPayDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->maxPayDate = $date;

        return $clone;
    }

    public function includePositions(bool $includePositions = true): static
    {
        $clone = clone $this;
        $clone->includePositions = $includePositions;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return self::compact([
            ...$this->pagination(),
            'minInvoiceDate' => self::date($this->minInvoiceDate),
            'maxInvoiceDate' => self::date($this->maxInvoiceDate),
            'shopId' => $this->shopIds,
            'orderStateId' => $this->orderStateIds,
            'tag' => $this->tags,
            'minPayDate' => self::date($this->minPayDate),
            'maxPayDate' => self::date($this->maxPayDate),
            'includePositions' => $this->includePositions ? 'true' : null,
        ]);
    }
}
