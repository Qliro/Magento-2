<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * Qliro refused the purchase before the store had an order for it, so there is nothing to place
 */
class OrderRefusedException extends LocalizedException
{
}
