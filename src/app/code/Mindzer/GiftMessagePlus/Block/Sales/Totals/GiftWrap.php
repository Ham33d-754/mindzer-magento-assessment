<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Block\Sales\Totals;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use Mindzer\GiftMessagePlus\Model\Total\Quote\GiftWrapFee;

/**
 * Adds a "Gift Wrapping" row to order / invoice / credit memo totals (storefront, admin and emails).
 *
 * Magento\Sales\Block\Order\Totals (and its admin subclass) calls initTotals() on each of its child blocks.
 */
class GiftWrap extends AbstractBlock
{
    public function initTotals(): self
    {
        $parent = $this->getParentBlock();
        $source = $parent ? $parent->getSource() : null;
        if (!$source) {
            return $this;
        }

        $amount = (float) $source->getData('mindzer_giftwrap_amount');
        if ($amount <= 0) {
            return $this;
        }

        $parent->addTotal(new DataObject([
            'code' => GiftWrapFee::CODE,
            'value' => $amount,
            'base_value' => (float) $source->getData('base_mindzer_giftwrap_amount'),
            'label' => __('Gift Wrapping'),
        ]), 'shipping');

        return $this;
    }
}
