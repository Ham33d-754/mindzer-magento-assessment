<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Plugin\Quote;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Processor;
use Mindzer\GiftMessagePlus\Model\Config;
use Mindzer\GiftMessagePlus\Model\GiftRequest;
use Mindzer\GiftMessagePlus\Plugin\Catalog\SeparateGiftLinesPlugin;

/**
 * Sets the gift message and gift wrap columns of a cart line.
 *
 * Processor::prepare() runs for every line touched by an add-to-cart or a cart line update.
 * The values are taken from the line's own "mindzer_gift_options" option (see SeparateGiftLinesPlugin),
 * not from the incoming request. The option is what decides which line a request lands on, so reading
 * it guarantees that a line's columns always match the line, and one line's message can never be
 * copied onto another line.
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

        $option = $item->getOptionByCode(SeparateGiftLinesPlugin::OPTION_CODE);
        if ($option === null) {
            // A line without gift options.
            $item->setData('mindzer_gift_message', null);
            $item->setData('mindzer_gift_wrap', 0);

            return $result;
        }

        $gift = $this->giftRequest->fromOptionValue((string) $option->getValue());
        if ($gift === null) {
            // Value written by an older version of the module (a hash): keep what the line already has.
            return $result;
        }

        $item->setData('mindzer_gift_message', $gift['message'] !== '' ? $gift['message'] : null);
        $item->setData('mindzer_gift_wrap', $gift['wrap'] ? 1 : 0);

        return $result;
    }
}
