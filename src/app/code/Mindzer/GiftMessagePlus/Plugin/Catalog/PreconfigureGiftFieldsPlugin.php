<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Plugin\Catalog;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\AbstractType;
use Magento\Framework\DataObject;
use Mindzer\GiftMessagePlus\Model\GiftRequest;

/**
 * When a cart line is edited (cart > Edit), Magento pre-fills the product page from the line's buy request
 * through Product::processBuyRequest(), which only keeps what the product type returns here (custom options,
 * configurable choices, ...). Adding the gift fields lets the gift form show the line's current message and
 * wrap choice, so saving the edit keeps them instead of wiping them.
 */
class PreconfigureGiftFieldsPlugin
{
    public function __construct(
        private readonly GiftRequest $giftRequest
    ) {
    }

    /**
     * @param AbstractType $subject
     * @param array $result
     * @param Product $product
     * @param DataObject $buyRequest
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterProcessBuyRequest(AbstractType $subject, $result, $product, $buyRequest)
    {
        if (!is_array($result) || !$buyRequest instanceof DataObject) {
            return $result;
        }

        $message = $this->giftRequest->getMessage($buyRequest);
        if ($message !== '') {
            $result[GiftRequest::FIELD_MESSAGE] = $message;
        }
        if ($this->giftRequest->isWrapRequested($buyRequest)) {
            $result[GiftRequest::FIELD_WRAP] = 1;
        }

        return $result;
    }
}
