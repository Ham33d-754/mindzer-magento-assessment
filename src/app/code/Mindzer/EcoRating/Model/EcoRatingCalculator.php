<?php
declare(strict_types=1);

namespace Mindzer\EcoRating\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;

/**
 * Calculates an A-E eco rating from the product's (or its variants') materials and weight.
 *
 * Performance notes: this class no longer loads products itself. The caller passes products that
 * already carry the attributes it needs (material, weight, sku, eco_collection, performance_fabric),
 * and the variants of a configurable product. Previously every product and every variant was
 * reloaded with ProductRepository::getById(..., forceReload: true), i.e. a full EAV load per product.
 */
class EcoRatingCalculator
{
    /** Product attributes the calculator reads; callers must add these to their collections. */
    public const REQUIRED_ATTRIBUTES = ['name', 'sku', 'material', 'weight', 'eco_collection', 'performance_fabric'];

    private const MIN_WEIGHT_KG = 0.1;
    private const DEFAULT_CO2_PER_KG = 6.0;
    private const ECO_COLLECTION_MULTIPLIER = 0.6;
    private const PERFORMANCE_FABRIC_MULTIPLIER = 1.15;
    private const MIN_CONFIDENCE = 0.5;
    private const LOW_CONFIDENCE_PENALTY = 1.1;
    private const MATERIAL_CO2_PER_KG = [
        'organic cotton' => 2.0,
        'hemp' => 1.8,
        'bamboo' => 2.2,
        'recycled' => 2.5,
        'linen' => 2.6,
        'cotton' => 4.5,
        'wool' => 5.5,
        'fleece' => 6.5,
        'cocona® performance fabric' => 6.0,
        'polyester' => 8.0,
        'nylon' => 8.5,
        'spandex' => 8.5,
        'lycra®' => 8.5,
        'lumatech™' => 9.0,
        'heattec®' => 9.0,
        'cooltech™' => 9.0,
        'evercool™' => 9.0,
        'microfiber' => 8.0,
        'mesh' => 7.5,
        'leather' => 11.0,
        'metal' => 10.0,
        'plastic' => 9.5,
    ];

    private const THRESHOLDS = [
        'A' => 4.0,
        'B' => 6.0,
        'C' => 7.2,
        'D' => 8.1,
    ];

    /** @var array<string, string>|null material option id => decoded label */
    private ?array $materialLabels = null;

    public function __construct(
        private readonly EmissionCalculator $emissionCalculator
    ) {
    }

    /**
     * @param ProductInterface $product
     * @param ProductInterface[]|null $variants Pre-loaded child products of a configurable product.
     *        When null they are loaded through the product type (slow path, kept for other callers).
     */
    public function calculate(ProductInterface $product, ?array $variants = null): string
    {
        if ($product->getTypeId() === Configurable::TYPE_CODE) {
            if ($variants === null) {
                $variants = $product->getTypeInstance()->getUsedProducts($product);
            }
        } else {
            $variants = [];
        }
        $variants = $variants ?: [$product];

        $parentMaterials = $this->getMaterials($product);
        $scores = [];
        foreach ($variants as $variant) {
            $materials = $this->getMaterials($variant) ?: $parentMaterials;
            $weight = max((float) $variant->getWeight(), self::MIN_WEIGHT_KG);
            $scores[] = $this->getCo2PerKg($materials) * $weight;
        }

        $co2 = array_sum($scores) / count($scores);
        if ((bool) $product->getData('eco_collection')) {
            $co2 *= self::ECO_COLLECTION_MULTIPLIER;
        }
        if ((bool) $product->getData('performance_fabric')) {
            $co2 *= self::PERFORMANCE_FABRIC_MULTIPLIER;
        }

        $confidence = $this->emissionCalculator->calculate($co2);
        if ($confidence < self::MIN_CONFIDENCE) {
            $co2 *= self::LOW_CONFIDENCE_PENALTY;
        }

        foreach (self::THRESHOLDS as $rating => $limit) {
            if ($co2 <= $limit) {
                return $rating;
            }
        }

        return 'E';
    }

    /**
     * @return string[] Material labels of the product (the "material" attribute is a multiselect).
     */
    public function getMaterials(ProductInterface $product): array
    {
        $value = (string) $product->getData('material');
        if ($value === '') {
            return [];
        }

        $labels = $this->getMaterialLabels($product);
        $result = [];
        foreach (explode(',', $value) as $optionId) {
            $optionId = trim($optionId);
            if (isset($labels[$optionId])) {
                $result[] = $labels[$optionId];
            }
        }

        return $result;
    }

    /**
     * Loads all material option labels once. The old code called Source\Table::getOptionText() per value,
     * which runs a separate database query for each option id on each product.
     *
     * @return array<string, string>
     */
    private function getMaterialLabels(ProductInterface $product): array
    {
        if ($this->materialLabels !== null) {
            return $this->materialLabels;
        }

        $this->materialLabels = [];
        if (!$product instanceof Product) {
            return $this->materialLabels;
        }

        $attribute = $product->getResource()->getAttribute('material');
        if (!$attribute) {
            return $this->materialLabels;
        }

        foreach ($attribute->getSource()->getAllOptions(false) as $option) {
            $label = (string) ($option['label'] ?? '');
            if ($label !== '') {
                $this->materialLabels[(string) $option['value']] =
                    html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $this->materialLabels;
    }

    private function getCo2PerKg(array $materials): float
    {
        if (!$materials) {
            return self::DEFAULT_CO2_PER_KG;
        }

        $factors = array_map(
            static fn (string $m): float => self::MATERIAL_CO2_PER_KG[mb_strtolower($m)] ?? self::DEFAULT_CO2_PER_KG,
            $materials
        );

        return array_sum($factors) / count($factors);
    }
}
