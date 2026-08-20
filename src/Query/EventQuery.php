<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

use BillbeeDe\BillbeeAPI\Type\EventType;
use DateTimeInterface;

final class EventQuery extends Query
{
    private ?DateTimeInterface $minDate = null;

    private ?DateTimeInterface $maxDate = null;

    /** @var list<int> */
    private array $typeIds = [];

    private ?int $orderId = null;

    public function minDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->minDate = $date;

        return $clone;
    }

    public function maxDate(?DateTimeInterface $date): static
    {
        $clone = clone $this;
        $clone->maxDate = $date;

        return $clone;
    }

    public function typeIds(int ...$typeIds): static
    {
        $clone = clone $this;
        $clone->typeIds = self::uniqueList(array_values($typeIds));

        return $clone;
    }

    /**
     * Same filter, expressed with the enum instead of raw ids.
     */
    public function types(EventType ...$types): static
    {
        return $this->typeIds(...array_map(static fn (EventType $t): int => $t->value, $types));
    }

    public function orderId(?int $orderId): static
    {
        $clone = clone $this;
        $clone->orderId = $orderId;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return self::compact([
            ...$this->pagination(),
            'minDate' => self::date($this->minDate),
            'maxDate' => self::date($this->maxDate),
            'typeId' => $this->typeIds,
            'orderId' => $this->orderId,
        ]);
    }
}
