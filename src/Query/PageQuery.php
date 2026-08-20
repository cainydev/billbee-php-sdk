<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Query;

/**
 * A query for list endpoints whose only parameters are page and pageSize.
 */
final class PageQuery extends Query
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return self::compact($this->pagination());
    }
}
