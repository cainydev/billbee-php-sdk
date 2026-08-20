<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\SendMode;
use InvalidArgumentException;

final class MessageForCustomer
{
    public function __construct(
        public SendMode $sendMode,

        /** @var TranslatableText[] */
        public array $subject,

        /** @var TranslatableText[] */
        public array $body,

        #[BillbeeProperty('AlternativeMail')]
        public string $alternativeEmailAddress,
    ) {
    }
}
