<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Order;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;

/**
 * What the fees Qliro charged add to the totals of an order, in both of its currencies
 */
class FeeAmounts
{
    /**
     * Set on orders whose base totals and tax hold the fee. Documents of older orders are totalled
     * as those orders were, or they would not match them.
     */
    public const BOOKED_IN_FULL = 'qliroone_fees_booked_in_full';

    /**
     * @param Order $order
     * @return array{amount: float, base_amount: float, tax: float, base_tax: float} VAT included, and the VAT in it
     */
    public function of(Order $order): array
    {
        $payment = $order->getPayment();
        /** @var mixed $fees */
        $fees = $payment instanceof Payment ? $payment->getAdditionalInformation('qliroone_fees') : null;
        $amount = 0.0;
        $tax = 0.0;

        foreach (is_array($fees) ? $fees : [] as $fee) {
            $incVat = (float)($fee['PricePerItemIncVat'] ?? 0);
            $amount += $incVat;
            // Qliro's own split, the rate on a fee line can say 0 with VAT in the price
            $tax += isset($fee['PricePerItemExVat']) ? $incVat - (float)$fee['PricePerItemExVat'] : 0.0;
        }

        $rate = (float)$order->getBaseToOrderRate() ?: 1.0;

        return [
            'amount' => round($amount, 2),
            'base_amount' => round($amount / $rate, 2),
            'tax' => round($tax, 2),
            'base_tax' => round($tax / $rate, 2),
        ];
    }

    /**
     * The price a fee row shows. Beside a tax row that holds the VAT of the fee it is the one without
     * VAT, unless the store shows its subtotals with tax
     *
     * @param array $fee
     * @param Order $order
     * @param bool $isInclTax
     * @return float
     */
    public function shown(array $fee, Order $order, bool $isInclTax): float
    {
        $key = $isInclTax || !isset($fee['PricePerItemExVat']) || !$this->isBookedInFull($order)
            ? 'PricePerItemIncVat'
            : 'PricePerItemExVat';

        return (float)($fee[$key] ?? 0);
    }

    /**
     * @param Order $order
     * @return bool
     */
    public function isBookedInFull(Order $order): bool
    {
        $payment = $order->getPayment();

        return $payment instanceof Payment && (bool)$payment->getAdditionalInformation(self::BOOKED_IN_FULL);
    }

    /**
     * @param Order $order
     * @return void
     */
    public function markBookedInFull(Order $order): void
    {
        $payment = $order->getPayment();

        if ($payment instanceof Payment) {
            $payment->setAdditionalInformation(self::BOOKED_IN_FULL, true);
        }
    }
}
