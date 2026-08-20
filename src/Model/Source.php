<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class Source
{
    public function __construct(
        public ?int $id = null,

        public ?string $source = null,

        public ?string $sourceId = null,

        public ?string $apiAccountName = null,

        public ?int $apiAccountId = null,

        public ?float $exportFactor = null,

        public ?bool $stockSyncInactive = null,

        public ?float $stockSyncMin = null,

        public ?float $stockSyncMax = null,

        public ?float $unitsPerItem = null,

        /** @var array<array<string, mixed>>|null */
        public ?array $custom = null,
    ) {
    }
}
