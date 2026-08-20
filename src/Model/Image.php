<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class Image
{
    public function __construct(
        public int $id,

        public ?string $url = null,

        public ?string $thumbPathExt = null,

        public ?string $thumbUrl = null,

        public ?int $position = null,

        public bool $isDefault = true,

        public int $articleId = 0,
    ) {
    }
}
