<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Plugin\Quote;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Processor;
use Mindzer\GiftMessagePlus\Model\Config;
use Mindzer\GiftMessagePlus\Model\GiftRequest;

/**
 * Copies the gift message and gift wrap choice from the add-to-cart request to the cart item.
 *
 * Processor::prepare() is called for every product added to the cart (and again when a cart
 * line is reconfigured), with the buy request that came from the product page form.
 */
class ItemProcessorPlugin
{
    public function __construct(
        private readonly Config $config,
        private readonly GiftRequest $giftRequest
    ) {
    }

    /**
     * @param Processor $subject
     * @param mixed $result
     * @param Item $item
     * @param DataObject $request
     * @param Product $candidate
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterPrepare(
        Processor $subject,
        $result,
        Item $item,
        DataObject $request,
        Product $candidate
    ) {
        if ($item->getParentItem()) {
            return $result;
        }

        $quote = $item->getQuote();
        $storeId = (int) ($quote ? $quote->getStoreId() : $item->getStoreId());
        if (!$this->config->isEnabled($storeId)) {
            return $result;
        }

        $message = $this->giftRequest->getMessage($request);
        $item->setData('mindzer_gift_message', $message !== '' ? $message : null);
        $item->setData('mindzer_gift_wrap', $this->giftRequest->isWrapRequested($request) ? 1 : 0);

        return $result;
    }
}
