<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Model\Total\Quote;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\Total\AbstractTotal;
use Mindzer\GiftMessagePlus\Model\Config;

/**
 * Adds the gift wrap fee to the cart totals: fee x number of wrapped units.
 *
 * Total::setTotalAmount() stores the amount as "mindzer_giftwrap_amount" (and the base amount as
 * "base_mindzer_giftwrap_amount"). The totals collector copies those onto the quote address, and
 * etc/fieldset.xml copies them from the address to the order when it is placed.
 */
class GiftWrapFee extends AbstractTotal
{
    public const CODE = 'mindzer_giftwrap';

    public function __construct(
        private readonly Config $config,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
        $this->setCode(self::CODE);
    }

    public function collect(
        Quote $quote,
        ShippingAssignmentInterface $shippingAssignment,
        Total $total
    ) {
        parent::collect($quote, $shippingAssignment, $total);

        // Always start from zero so an address never keeps a stale fee from an earlier collect.
        $total->setTotalAmount(self::CODE, 0);
        $total->setBaseTotalAmount(self::CODE, 0);

        $items = $shippingAssignment->getItems();
        if (!count($items)) {
            return $this;
        }

        $storeId = (int) $quote->getStoreId();
        if (!$this->config->isEnabled($storeId)) {
            return $this;
        }

        $wrappedQty = 0.0;
        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }
            if ((int) $item->getData('mindzer_gift_wrap') === 1) {
                $wrappedQty += (float) $item->getQty();
            }
        }
        if ($wrappedQty <= 0) {
            return $this;
        }

        $baseAmount = $wrappedQty * $this->config->getWrapFee($storeId);
        $amount = $this->priceCurrency->convert($baseAmount, $quote->getStore());

        $total->setBaseTotalAmount(self::CODE, $baseAmount);
        $total->setTotalAmount(self::CODE, $amount);

        return $this;
    }

    /**
     * Read the amount with getData(), not getTotalAmount(): when totals are displayed (cart, REST,
     * GraphQL), TotalsReader passes a new Total built with setData() from the quote address data.
     * That object's internal totalAmounts array is empty, so getTotalAmount() would always return 0
     * and the "Gift Wrapping" line would disappear. Core collectors (shipping, discount) do the same.
     */
    public function fetch(Quote $quote, Total $total)
    {
        $amount = (float) $total->getData(self::CODE . '_amount');
        if ($amount <= 0) {
            return [];
        }

        return [
            'code' => self::CODE,
            'title' => __('Gift Wrapping'),
            'value' => $amount,
        ];
    }
}
