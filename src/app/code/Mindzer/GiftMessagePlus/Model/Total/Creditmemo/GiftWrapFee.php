<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Model\Total\Creditmemo;

use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Total\AbstractTotal;

/**
 * Refunds the gift wrap fee with the first (non-cancelled) credit memo of an order that was charged for it.
 */
class GiftWrapFee extends AbstractTotal
{
    public function collect(Creditmemo $creditmemo)
    {
        $order = $creditmemo->getOrder();
        $amount = (float) $order->getData('mindzer_giftwrap_amount');
        $baseAmount = (float) $order->getData('base_mindzer_giftwrap_amount');
        if ($amount <= 0) {
            return $this;
        }

        foreach ($order->getCreditmemosCollection() as $previousCreditmemo) {
            if ((int) $previousCreditmemo->getState() !== Creditmemo::STATE_CANCELED
                && (float) $previousCreditmemo->getData('mindzer_giftwrap_amount') > 0
            ) {
                return $this;
            }
        }

        $creditmemo->setData('mindzer_giftwrap_amount', $amount);
        $creditmemo->setData('base_mindzer_giftwrap_amount', $baseAmount);
        $creditmemo->setGrandTotal($creditmemo->getGrandTotal() + $amount);
        $creditmemo->setBaseGrandTotal($creditmemo->getBaseGrandTotal() + $baseAmount);

        return $this;
    }
}
