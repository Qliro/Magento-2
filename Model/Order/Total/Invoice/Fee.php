<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Order\Total\Invoice;

use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\Total\AbstractTotal;
use Qliro\QliroOne\Model\Order\FeeAmounts;

/**
 * Puts the fees on the first invoice, collected after Magento's tax total
 */
class Fee extends AbstractTotal
{
    /**
     * @param FeeAmounts $feeAmounts
     * @param array $data
     */
    public function __construct(
        private readonly FeeAmounts $feeAmounts,
        array $data = []
    ) {
        parent::__construct($data);
    }

    /**
     * Collect totals
     *
     * @param Invoice $invoice
     * @return $this
     */
    public function collect(Invoice $invoice)
    {
        $order = $invoice->getOrder();

        if ((float)$order->getTotalInvoiced() > 0) {
            return $this;
        }

        $fee = $this->feeAmounts->of($order);

        if (!$this->feeAmounts->isBookedInFull($order)) {
            if ($fee['amount'] > 0) {
                $invoice->setGrandTotal($invoice->getGrandTotal() + $fee['amount']);
                $invoice->setBaseGrandTotal($invoice->getBaseGrandTotal() + $fee['amount']);
            }

            return $this;
        }

        if ($invoice->isLast()) {
            // Magento put all the tax left on the order here, the VAT of the fee with it
            $invoice->setGrandTotal($invoice->getGrandTotal() + $fee['amount'] - $fee['tax']);
            $invoice->setBaseGrandTotal($invoice->getBaseGrandTotal() + $fee['base_amount'] - $fee['base_tax']);

            return $this;
        }

        $invoice->setGrandTotal($invoice->getGrandTotal() + $fee['amount']);
        $invoice->setBaseGrandTotal($invoice->getBaseGrandTotal() + $fee['base_amount']);
        $invoice->setTaxAmount($invoice->getTaxAmount() + $fee['tax']);
        $invoice->setBaseTaxAmount($invoice->getBaseTaxAmount() + $fee['base_tax']);

        return $this;
    }
}
