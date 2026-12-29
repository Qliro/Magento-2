<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Order\Total\Creditmemo;

use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Total\AbstractTotal;
use Qliro\QliroOne\Api\Admin\CreditMemo\InvoiceFeeTotalValidatorInterface;
use Qliro\QliroOne\Model\Order\FeeAmounts;

/**
 * Returns the fees with the memo that completes the refund
 */
class Fee extends AbstractTotal
{
    /**
     * @param InvoiceFeeTotalValidatorInterface $invoiceFeeTotalValidator
     * @param array $data
     */
    public function __construct(
        private readonly InvoiceFeeTotalValidatorInterface $invoiceFeeTotalValidator,
        array $data = []
    ) {
        parent::__construct($data);
    }

    /**
     * Collect totals
     *
     * @param Creditmemo $creditmemo
     * @return $this
     */
    public function collect(Creditmemo $creditmemo)
    {
        $order = $creditmemo->getOrder();
        $feeAmounts = new FeeAmounts();
        $fee = $feeAmounts->of($order);

        if ($fee['amount'] === 0.0) {
            return $this;
        }

        $isBookedInFull = $feeAmounts->isBookedInFull($order);

        if ($isBookedInFull) {
            // The fee goes back whole or not at all, and the check below reads the total without it
            $this->takeOutTheFeeTax($creditmemo, $fee['tax'], $fee['base_tax']);
        }

        if (!$this->invoiceFeeTotalValidator->setCreditMemo($creditmemo)->validate(false)) {
            return $this;
        }

        if (!$isBookedInFull) {
            if ($fee['amount'] > 0) {
                $creditmemo->setGrandTotal($creditmemo->getGrandTotal() + $fee['amount']);
                $creditmemo->setBaseGrandTotal($creditmemo->getBaseGrandTotal() + $fee['amount']);
            }

            return $this;
        }

        $creditmemo->setGrandTotal($creditmemo->getGrandTotal() + $fee['amount']);
        $creditmemo->setBaseGrandTotal($creditmemo->getBaseGrandTotal() + $fee['base_amount']);
        $creditmemo->setTaxAmount($creditmemo->getTaxAmount() + $fee['tax']);
        $creditmemo->setBaseTaxAmount($creditmemo->getBaseTaxAmount() + $fee['base_tax']);

        return $this;
    }

    /**
     * Magento puts all the tax left on the last memo, the VAT of the fee with it
     *
     * @param Creditmemo $creditmemo
     * @param float $tax
     * @param float $baseTax
     * @return void
     */
    private function takeOutTheFeeTax(Creditmemo $creditmemo, float $tax, float $baseTax): void
    {
        $ownTax = (float)$creditmemo->getData(TaxBefore::KEY) + (float)$creditmemo->getShippingTaxAmount();

        foreach ($creditmemo->getAllItems() as $item) {
            $ownTax += (float)$item->getTaxAmount();
        }

        $extra = (float)$creditmemo->getTaxAmount() - $ownTax;

        // More than half of it, the rest of the difference is rounding
        if (($tax < 0 ? -$extra : $extra) <= abs($tax) / 2) {
            return;
        }

        $creditmemo->setTaxAmount($creditmemo->getTaxAmount() - $tax);
        $creditmemo->setBaseTaxAmount($creditmemo->getBaseTaxAmount() - $baseTax);
        $creditmemo->setGrandTotal($creditmemo->getGrandTotal() - $tax);
        $creditmemo->setBaseGrandTotal($creditmemo->getBaseGrandTotal() - $baseTax);
    }
}
