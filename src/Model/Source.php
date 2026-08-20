<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Type\Partner;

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

    /**
     * The shop channel as a {@see Partner} case, or null when Billbee reports a
     * channel this SDK release does not know. The raw value stays in
     * {@see self::$source}.
     */
    public function partner(): ?Partner
    {
        return $this->source === null ? null : Partner::tryFrom($this->source);
    }
}
