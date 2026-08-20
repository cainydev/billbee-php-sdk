<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Response;

/**
 * The `Paging` block of a Billbee list envelope.
 */
final readonly class Paging
{
    public function __construct(
        public int $page = 1,
        public int $totalPages = 0,
        public int $totalRows = 0,
        public int $pageSize = 0,
    ) {
    }

    public function hasMorePages(): bool
    {
        return $this->page < $this->totalPages;
    }

    public function nextPage(): ?int
    {
        return $this->hasMorePages() ? $this->page + 1 : null;
    }
}
