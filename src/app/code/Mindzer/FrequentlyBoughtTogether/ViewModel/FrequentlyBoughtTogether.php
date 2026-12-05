<?php
declare(strict_types=1);

namespace Mindzer\FrequentlyBoughtTogether\ViewModel;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type as ProductType;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Supplies the data for the "Frequently Bought Together" block on the product page.
 *
 * Only related products that can be added to the cart in one click are offered: enabled, visible,
 * salable, and simple/virtual products without required custom options. A configurable product, for
 * example, cannot be added without the customer choosing a size/colour, so it is skipped.
 */
class FrequentlyBoughtTogether implements ArgumentInterface
{
    public const MAX_ITEMS = 3;

    private const ONE_CLICK_TYPES = [ProductType::TYPE_SIMPLE, ProductType::TYPE_VIRTUAL];

    /** @var array<int, Product[]> */
    private array $itemsByProduct = [];

    public function __construct(
        private readonly CatalogConfig $catalogConfig,
        private readonly Visibility $visibility,
        private readonly ImageHelper $imageHelper,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResolverInterface $localeResolver,
        private readonly Json $json,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * Up to MAX_ITEMS related products, in the order set in the admin "Related Products" grid.
     *
     * @return Product[]
     */
    public function getItems(Product $product): array
    {
        $productId = (int) $product->getId();
        if (isset($this->itemsByProduct[$productId])) {
            return $this->itemsByProduct[$productId];
        }

        $collection = $product->getRelatedProductCollection()
            ->addAttributeToSelect($this->catalogConfig->getProductAttributes())
            ->addAttributeToSelect('required_options')
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('type_id', ['in' => self::ONE_CLICK_TYPES])
            ->setVisibility($this->visibility->getVisibleInCatalogIds())
            ->addStoreFilter()
            ->addMinimalPrice()
            ->addFinalPrice()
            ->addTaxPercents()
            ->addUrlRewrite()
            ->setPositionOrder();

        $items = [];
        foreach ($collection as $item) {
            /** @var Product $item */
            if ((int) $item->getData('required_options') === 1 || !$item->isSaleable()) {
                continue;
            }
            $item->setDoNotUseCategoryId(true);
            $items[] = $item;
            if (count($items) === self::MAX_ITEMS) {
                break;
            }
        }

        return $this->itemsByProduct[$productId] = $items;
    }

    /**
     * The block is only useful when the main product itself can be bought (Hyva only renders the
     * add-to-cart form for salable products) and there is at least one related product to offer.
     */
    public function canShow(Product $product): bool
    {
        return $product->isSaleable() && $this->getItems($product) !== [];
    }

    /**
     * Final price in the current display currency (what the customer sees on the page).
     */
    public function getFinalPrice(Product $product): float
    {
        return (float) $product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE)->getAmount()->getValue();
    }

    /**
     * @param float $amount Amount already in the current display currency
     */
    public function formatPrice(float $amount): string
    {
        return $this->priceCurrency->format($amount, false);
    }

    public function getImageUrl(Product $product): string
    {
        return (string) $this->imageHelper->init($product, 'product_small_image')->getUrl();
    }

    /**
     * Initial state for the Alpine.js component.
     */
    public function getJsConfig(Product $product): string
    {
        $items = [];
        foreach ($this->getItems($product) as $item) {
            $items[] = ['id' => (int) $item->getId(), 'price' => $this->getFinalPrice($item)];
        }

        return $this->json->serialize([
            'mainProductId' => (int) $product->getId(),
            'mainPrice' => $this->getFinalPrice($product),
            'items' => $items,
            'currency' => $this->storeManager->getStore()->getCurrentCurrencyCode(),
            'locale' => str_replace('_', '-', $this->localeResolver->getLocale()),
        ]);
    }
}
