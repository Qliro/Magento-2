<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Order\Total\Creditmemo;

use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Total\AbstractTotal;

/**
 * Keeps the tax other totals, the FPT among them, put on the memo before Magento's own tax total
 */
class TaxBefore extends AbstractTotal
{
    public const KEY = 'qliroone_tax_before';

    /**
     * Collect totals
     *
     * @param Creditmemo $creditmemo
     * @return $this
     */
    public function collect(Creditmemo $creditmemo)
    {
        $creditmemo->setData(self::KEY, (float)$creditmemo->getTaxAmount());

        return $this;
    }
}
