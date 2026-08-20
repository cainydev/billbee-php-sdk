<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

use DateTimeInterface;

final class ProductQuery extends Query
{
    private ?DateTimeInterface $minCreatedAt = null;

    public function minCreatedAt(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->minCreatedAt = $date;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return self::compact([
            ...$this->pagination(),
            'minCreatedAt' => self::date($this->minCreatedAt),
        ]);
    }
}
