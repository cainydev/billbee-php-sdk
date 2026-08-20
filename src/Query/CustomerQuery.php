<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

/**
 * Billbee's customer list endpoints take page/pageSize only.
 */
final class CustomerQuery extends Query
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return self::compact($this->pagination());
    }
}
