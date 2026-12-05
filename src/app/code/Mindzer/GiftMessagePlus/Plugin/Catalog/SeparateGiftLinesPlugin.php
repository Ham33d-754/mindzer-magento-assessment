<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Plugin\Catalog;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\AbstractType;
use Magento\Framework\DataObject;
use Mindzer\GiftMessagePlus\Model\GiftRequest;

/**
 * Magento merges a new add-to-cart into an existing cart line when the product and its custom
 * options match (Quote\Item::representProduct()). The buy request is ignored in that comparison,
 * so without this plugin "Mug + message A" and "Mug + message B" collapse into one line and the
 * second message silently overwrites the first.
 *
 * The gift choice is added as a custom option ("mindzer_gift_options") on the cart candidate, so it
 * becomes part of the comparison: identical gift choices still merge, different ones become separate
 * lines. The option stores the full choice (message + wrap), and Plugin\Quote\ItemProcessorPlugin
 * reads each line's message from it, so a line can only ever show its own message.
 */
class SeparateGiftLinesPlugin
{
    public const OPTION_CODE = 'mindzer_gift_options';

    public function __construct(
        private readonly GiftRequest $giftRequest
    ) {
    }

    /**
     * @param AbstractType $subject
     * @param array|string $result Array of cart candidates, or an error message string
     * @param DataObject $buyRequest
     * @return array|string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterPrepareForCartAdvanced(AbstractType $subject, $result, DataObject $buyRequest)
    {
        if (!is_array($result) || $result === []) {
            return $result;
        }

        $message = $this->giftRequest->getMessage($buyRequest);
        $wrap = $this->giftRequest->isWrapRequested($buyRequest);
        if ($message === '' && !$wrap) {
            return $result;
        }

        $value = $this->giftRequest->toOptionValue($message, $wrap);
        foreach ($result as $candidate) {
            // Only top-level lines (simple, configurable parent, bundle parent, each grouped item);
            // children of configurable/bundle products follow their parent line.
            if ($candidate instanceof Product && !$candidate->getParentProductId()) {
                $candidate->addCustomOption(self::OPTION_CODE, $value);
            }
        }

        return $result;
    }
}
