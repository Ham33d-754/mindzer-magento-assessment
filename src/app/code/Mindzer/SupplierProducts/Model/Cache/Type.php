<?php
declare(strict_types=1);

namespace Mindzer\SupplierProducts\Model\Cache;

use Magento\Framework\App\Cache\Type\FrontendPool;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;

/**
 * Own cache type so the supplier product list can be flushed (or disabled) in System > Cache Management.
 */
class Type extends TagScope
{
    public const TYPE_IDENTIFIER = 'mindzer_supplier_products';
    public const CACHE_TAG = 'MINDZER_SUPPLIER_PRODUCTS';

    public function __construct(FrontendPool $cacheFrontendPool)
    {
        parent::__construct($cacheFrontendPool->get(self::TYPE_IDENTIFIER), self::CACHE_TAG);
    }
}
