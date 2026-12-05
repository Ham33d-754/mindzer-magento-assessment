<?php
declare(strict_types=1);

namespace Mindzer\EcoRating\Block;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Mindzer\EcoRating\Model\EcoRatingCalculator;

/**
 * "Eco Ratings in this category" panel on category pages.
 *
 * Performance (Part 3):
 *  - The block used to be declared cacheable="false" in layout, which turns off Full Page Cache for the
 *    whole category page. It is now cacheable and exposes cache identities instead, so FPC and the
 *    block_html cache are invalidated when the category or one of its products changes.
 *  - Products are loaded in one collection with only the attributes the calculator needs, and the
 *    variants of all configurable products in one more query, instead of one full repository load
 *    per product and per variant.
 */
class CategoryEcoPanel extends Template implements IdentityInterface
{
    private const CACHE_LIFETIME = 86400;

    /** @var array<int, array{name: string, rating: string, materials: string}>|null */
    private ?array $ratings = null;

    /** @var int[]|null */
    private ?array $productIds = null;

    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly CollectionFactory $collectionFactory,
        private readonly ResourceConnection $resourceConnection,
        private readonly EcoRatingCalculator $calculator,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _construct()
    {
        parent::_construct();
        $this->addData(['cache_lifetime' => self::CACHE_LIFETIME]);
    }

    public function getCacheKeyInfo()
    {
        $category = $this->getCurrentCategory();

        return array_merge(parent::getCacheKeyInfo(), [
            'mindzer_eco_panel',
            $category ? (int) $category->getId() : 0,
        ]);
    }

    public function getIdentities()
    {
        $category = $this->getCurrentCategory();
        if (!$category) {
            return [];
        }

        // Magento asks every block on the page for its identities, even when this block's HTML came from
        // the block cache. Use the ratings' product ids if they were just calculated, otherwise fetch only
        // the ids (one query) instead of calculating all ratings again.
        if ($this->productIds === null) {
            $storeId = (int) $this->_storeManager->getStore()->getId();
            $this->productIds = array_map('intval', $this->createCategoryCollection($category, $storeId)->getAllIds());
        }

        $identities = [Category::CACHE_TAG . '_' . $category->getId()];
        foreach ($this->productIds as $productId) {
            $identities[] = Product::CACHE_TAG . '_' . $productId;
        }

        return $identities;
    }

    public function getRatings(): array
    {
        if ($this->ratings !== null) {
            return $this->ratings;
        }

        $this->ratings = [];
        $category = $this->getCurrentCategory();
        if (!$category) {
            return $this->ratings;
        }

        $storeId = (int) $this->_storeManager->getStore()->getId();

        /** @var Product[] $products */
        $products = $this->createCategoryCollection($category, $storeId)->getItems();
        $variantsByParent = $this->loadVariants($products, $storeId);

        $this->productIds = [];
        foreach ($products as $product) {
            $productId = (int) $product->getId();
            $this->productIds[] = $productId;
            $this->ratings[] = [
                'name' => (string) $product->getName(),
                'rating' => $this->calculator->calculate($product, $variantsByParent[$productId] ?? null),
                'materials' => implode(', ', $this->calculator->getMaterials($product)),
            ];
        }

        return $this->ratings;
    }

    /**
     * Loads the variants of every configurable product in $products with two queries in total.
     *
     * @param Product[] $products
     * @return array<int, Product[]> parent id => child products
     */
    private function loadVariants(array $products, int $storeId): array
    {
        $parentIds = [];
        foreach ($products as $product) {
            if ($product->getTypeId() === Configurable::TYPE_CODE) {
                $parentIds[] = (int) $product->getId();
            }
        }
        if (!$parentIds) {
            return [];
        }

        // Open Source links variants by entity_id (Adobe Commerce would use row_id here).
        $connection = $this->resourceConnection->getConnection();
        $links = $connection->fetchAll(
            $connection->select()
                ->from($this->resourceConnection->getTableName('catalog_product_super_link'), ['parent_id', 'product_id'])
                ->where('parent_id IN (?)', $parentIds)
        );
        if (!$links) {
            return [];
        }

        $childIds = array_unique(array_map(static fn (array $row): int => (int) $row['product_id'], $links));
        $children = $this->createProductCollection($storeId);
        $children->addIdFilter($childIds);
        $childItems = $children->getItems();

        $variantsByParent = [];
        foreach ($links as $row) {
            $child = $childItems[(int) $row['product_id']] ?? null;
            if ($child) {
                $variantsByParent[(int) $row['parent_id']][] = $child;
            }
        }

        return $variantsByParent;
    }

    /**
     * The products the panel lists: the same filters and order as the original module.
     */
    private function createCategoryCollection(Category $category, int $storeId): Collection
    {
        $collection = $this->createProductCollection($storeId);
        $collection->addCategoryFilter($category)
            ->addStoreFilter()
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => [
                Visibility::VISIBILITY_IN_CATALOG,
                Visibility::VISIBILITY_BOTH,
            ]])
            ->setOrder('entity_id', 'ASC');

        return $collection;
    }

    private function createProductCollection(int $storeId): Collection
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)
            ->addAttributeToSelect(EcoRatingCalculator::REQUIRED_ATTRIBUTES);

        return $collection;
    }

    private function getCurrentCategory(): ?Category
    {
        $category = $this->registry->registry('current_category');

        return $category instanceof Category ? $category : null;
    }
}
