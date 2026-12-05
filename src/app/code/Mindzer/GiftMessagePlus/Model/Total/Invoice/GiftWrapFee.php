<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Model\Total\Invoice;

use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\Total\AbstractTotal;

/**
 * Charges the order's gift wrap fee on the first (non-cancelled) invoice, the way Magento handles shipping.
 * Without this, the invoice grand total is lower than the order grand total and the order is never fully paid.
 */
class GiftWrapFee extends AbstractTotal
{
    public function collect(Invoice $invoice)
    {
        $order = $invoice->getOrder();
        $amount = (float) $order->getData('mindzer_giftwrap_amount');
        $baseAmount = (float) $order->getData('base_mindzer_giftwrap_amount');
        if ($amount <= 0) {
            return $this;
        }

        foreach ($order->getInvoiceCollection() as $previousInvoice) {
            if (!$previousInvoice->isCanceled()
                && (float) $previousInvoice->getData('mindzer_giftwrap_amount') > 0
            ) {
                return $this;
            }
        }

        $invoice->setData('mindzer_giftwrap_amount', $amount);
        $invoice->setData('base_mindzer_giftwrap_amount', $baseAmount);
        $invoice->setGrandTotal($invoice->getGrandTotal() + $amount);
        $invoice->setBaseGrandTotal($invoice->getBaseGrandTotal() + $baseAmount);

        return $this;
    }
}
