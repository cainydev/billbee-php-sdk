<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Model;

use BillbeeDe\BillbeeAPI\Serialization\Attribute\BillbeeProperty;
use BillbeeDe\BillbeeAPI\Type\DeliveryTime;
use BillbeeDe\BillbeeAPI\Type\Occasion;
use BillbeeDe\BillbeeAPI\Type\ProductCondition;
use BillbeeDe\BillbeeAPI\Type\ProductType;
use BillbeeDe\BillbeeAPI\Type\Recipient;
use BillbeeDe\BillbeeAPI\Type\Unit;
use BillbeeDe\BillbeeAPI\Type\VatIndex;

final class Product
{
    public function __construct(
        public ?int $id = null,

        public ProductType $type = ProductType::PRODUCT,

        /** @var TranslatableText[] $title */
        public ?array $title = null,

        /** @var TranslatableText[] $invoiceText */
        public array $invoiceText = [],

        /** @var TranslatableText[] $shortDescription */
        public array $shortDescription = [],

        /** @var Image[] $images */
        public array $images = [],

        /** @var TranslatableText[] $description */
        public array $description = [],

        /** @var TranslatableText[] $attributes */
        #[BillbeeProperty('BasicAttributes')]
        public array $attributes = [],

        #[BillbeeProperty('SKU')]
        public ?string $sku = null,

        #[BillbeeProperty('EAN')]
        public ?string $ean = null,

        /** @var ?Source[] $sources */
        public ?array $sources = [],

        public ?Category $category1 = null,

        public ?Category $category2 = null,

        public ?Category $category3 = null,

        public ?string $manufacturer = null,

        public VatIndex $vatIndex = VatIndex::NORMAL,

        public float $price = 0.00,

        public ?float $costPrice = null,

        #[BillbeeProperty('Vat1Rate')]
        public float $vatRateNormal = 0.00,

        #[BillbeeProperty('Vat2Rate')]
        public float $vatRateReduced = 0.00,

        /** @var TranslatableText[] $materials */
        public array $materials = [],

        /** @var TranslatableText[] $tags */
        public array $tags = [],

        public ?float $stockDesired = null,

        public ?float $stockCurrent = null,

        public ?float $stockWarning = null,

        public bool $lowStock = false,

        public ?string $stockCode = null,

        public ?float $stockReduceItemsPerSale = null,

        /** @var StockProduct[] $stocks */
        public array $stocks = [],

        public ?int $weight = null,

        public ?int $weightNet = null,

        public ?Unit $unit = null,

        public ?float $unitsPerItem = null,

        public ?float $soldAmount = null,

        public ?float $soldSumGross = null,

        public ?float $soldSumNet = null,

        public ?float $soldSumNetLast30Days = null,

        public ?float $soldSumGrossLast30Days = null,

        public ?float $soldAmountLast30Days = null,

        public ?int $shippingProductId = null,

        public bool $isDigital = false,

        public bool $isCustomizable = false,

        public ?DeliveryTime $deliveryTime = null,

        public ?Recipient $recipient = null,

        public ?Occasion $occasion = null,

        public ?string $countryOfOrigin = null,

        public ?string $exportDescription = null,

        /** @var TranslatableText[] $exportDescriptionMultiLanguage */
        public array $exportDescriptionMultiLanguage = [],

        public ?string $taricNumber = null,

        /** @var ProductCustomField[] $customFields */
        public array $customFields = [],

        public ?ProductCondition $condition = null,

        public ?float $widthCm = null,

        public ?float $lengthCm = null,

        public ?float $heightCm = null,

        /** @var ?BillOfMaterialProduct[] $billOfMaterial */
        public ?array $billOfMaterial = null,

        public ?bool $isDeactivated = null,
    ) {
    }
}
