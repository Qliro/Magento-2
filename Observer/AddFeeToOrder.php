<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Qliro\QliroOne\Model\Order\FeeAmounts;

class AddFeeToOrder implements ObserverInterface
{
    /**
     * Add the fees Qliro charged, and the VAT in them, to the order being placed
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        /** @var Order $order */
        $order = $observer->getData('order');
        $feeAmounts = new FeeAmounts();
        $fee = $feeAmounts->of($order);

        if ($fee['amount'] === 0.0) {
            return;
        }

        $order->setGrandTotal($order->getGrandTotal() + $fee['amount']);
        $order->setBaseGrandTotal($order->getBaseGrandTotal() + $fee['base_amount']);
        $order->setTaxAmount($order->getTaxAmount() + $fee['tax']);
        $order->setBaseTaxAmount($order->getBaseTaxAmount() + $fee['base_tax']);
        $feeAmounts->markBookedInFull($order);
        $this->addToAppliedTaxes($order, $fee);
    }

    /**
     * Magento writes the rows its tax report reads from these when it saves the order
     *
     * @param Order $order
     * @param array{amount: float, base_amount: float, tax: float, base_tax: float} $fee
     * @return void
     */
    private function addToAppliedTaxes(Order $order, array $fee): void
    {
        $attributes = $order->getExtensionAttributes();
        $exVat = $fee['amount'] - $fee['tax'];

        if ($fee['tax'] === 0.0 || $exVat === 0.0 || !$attributes) {
            return;
        }

        $percent = $fee['tax'] / $exVat * 100;
        $taxes = $attributes->getAppliedTaxes() ?? [];

        foreach ($taxes as $key => $tax) {
            // The rate worked out of rounded amounts is off by a fraction
            if (abs((float)$tax['percent'] - $percent) < 0.5) {
                $tax['amount'] = (float)$tax['amount'] + $fee['tax'];
                $tax['base_amount'] = (float)$tax['base_amount'] + $fee['base_tax'];
                $taxes[$key] = $tax;
                $attributes->setAppliedTaxes($taxes);

                return;
            }
        }

        $percent = round($percent);
        $taxes[] = [
            'id' => 'qliro_fee',
            'percent' => $percent,
            'amount' => $fee['tax'],
            'base_amount' => $fee['base_tax'],
            'extension_attributes' => [
                'rates' => [['code' => 'Qliro fee', 'title' => (string)__('Qliro fee'), 'percent' => $percent]],
            ],
        ];
        $attributes->setAppliedTaxes($taxes);
        // Unset on a cart without tax, and Magento then saves none of these
        $attributes->setConvertingFromQuote(true);
    }
}
