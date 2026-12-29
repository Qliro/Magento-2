<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Order\Total\Pdf;

use Magento\Sales\Model\Order\Pdf\Total\DefaultTotal;
use Qliro\QliroOne\Model\Order\FeeAmounts;

class Fee extends DefaultTotal
{

    /**
     * Get totals for display on PDF
     *
     * @return array
     */
    public function getTotalsForDisplay()
    {
        $qlirooneFees = $this->getOrder()->getPayment()->getAdditionalInformation('qliroone_fees');
        $fontSize = $this->getFontSize() ? $this->getFontSize() : 7;
        $total = null;
        if (is_array($qlirooneFees)) {
            foreach ($qlirooneFees as $qlirooneFee) {
                $amount = $this->getOrder()->formatPriceTxt((new FeeAmounts())->shown(
                    $qlirooneFee,
                    $this->getOrder(),
                    $this->_taxHelper->displaySalesSubtotalInclTax($this->getOrder()->getStoreId())
                ));
                $title = __($this->getTitle());
                $label = $title . ' (' . $qlirooneFee["Description"] . ')';
                $total[] = ['amount' => $amount, 'label' => $label, 'font_size' => $fontSize];
            }
        }
        return $total ? $total : [];
    }
}
