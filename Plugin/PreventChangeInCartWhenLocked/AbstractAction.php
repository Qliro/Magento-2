<?php

declare(strict_types=1);

/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */

namespace Qliro\QliroOne\Plugin\PreventChangeInCartWhenLocked;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\Data\CartInterface;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;

abstract class AbstractAction
{
    /**
     * Seconds the lock holds the cart, longer than a payment in a bank app takes
     */
    private const LOCK_LIFETIME = 1800;

    /**
     * @param LinkRepositoryInterface $linkRepository
     */
    public function __construct(
        private readonly LinkRepositoryInterface $linkRepository,
    )
    {
    }


    /**
     * Checks if the cart is locked due to an ongoing Qliro payment.
     *
     * @param CartInterface $quote The cart being checked for a locked state.
     * @return bool Returns true if the cart is locked; otherwise, false.
     * @throws LocalizedException Thrown if the cart is locked due to an ongoing Qliro payment.
     */
    protected function isLocked(CartInterface $quote): bool
    {
        if (!$quote->getId()) {
            return false;
        }

        try {
            $link = $this->linkRepository->getByQuoteId($quote->getId());
        } catch (NoSuchEntityException $e) {
            return false;
        }

        if (!$link->getIsLocked() || $this->isExpired($link)) {
            return false;
        }

        throw new LocalizedException(
            __('You have an ongoing Qliro payment. Go to the checkout to complete or cancel it')
        );
    }

    /**
     * A payment the buyer walked away from must not hold their cart and account for good
     *
     * @param LinkInterface $link
     * @return bool
     */
    private function isExpired(LinkInterface $link): bool
    {
        // A lock older than the locked_at column has only the time of its last change
        $lockedAt = strtotime(($link->getLockedAt() ?? (string)$link->getUpdatedAt()) . ' UTC');

        return $lockedAt !== false && $lockedAt < time() - self::LOCK_LIFETIME;
    }
}
