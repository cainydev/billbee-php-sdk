<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

final class WebHook
{
    public function __construct(
        public ?string $id = null,

        public ?string $webHookUri = null,

        public ?string $secret = null,

        public ?string $description = null,

        public bool $isPaused = false,

        /** @var array<string>|null */
        public ?array $filters = null,

        /** @var array<string, string> */
        public array $headers = [],

        /** @var array<string, mixed> */
        public array $properties = [],
    ) {
    }
}
