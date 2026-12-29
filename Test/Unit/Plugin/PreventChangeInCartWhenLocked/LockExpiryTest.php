<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Plugin\PreventChangeInCartWhenLocked;

use Magento\Checkout\Model\Session;
use Magento\Customer\Model\AccountManagement;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Plugin\PreventChangeInCartWhenLocked\Login;

/**
 * @see \Qliro\QliroOne\Plugin\PreventChangeInCartWhenLocked\AbstractAction
 */
class LockExpiryTest extends TestCase
{
    /**
     * @dataProvider locks
     */
    public function testALockHoldsOnlyWhileAPaymentCanBeUnderWay(
        bool $isLocked,
        ?int $lockedMinutesAgo,
        int $updatedMinutesAgo,
        bool $isRefused
    ): void {
        $time = fn (int $minutes): string => gmdate('Y-m-d H:i:s', time() - $minutes * 60);
        $link = $this->createMock(LinkInterface::class);
        $link->method('getIsLocked')->willReturn($isLocked);
        $link->method('getLockedAt')->willReturn($lockedMinutesAgo === null ? null : $time($lockedMinutesAgo));
        $link->method('getUpdatedAt')->willReturn($time($updatedMinutesAgo));
        $links = $this->createMock(LinkRepositoryInterface::class);
        $links->method('getByQuoteId')->willReturn($link);
        $quote = $this->createMock(Quote::class);
        $quote->method('getId')->willReturn(17);
        $session = $this->createMock(Session::class);
        $session->method('getQuote')->willReturn($quote);

        if ($isRefused) {
            $this->expectException(LocalizedException::class);
        }

        self::assertSame(
            ['name', 'pass'],
            (new Login($links, $session))->beforeAuthenticate($this->createMock(AccountManagement::class), 'name', 'pass')
        );
    }

    public static function locks(): array
    {
        return [
            'not locked' => [false, null, 0, false],
            'just locked' => [true, 1, 1, true],
            'abandoned' => [true, 31, 0, false],
            'locked before the column existed' => [true, null, 1, true],
            'abandoned before the column existed' => [true, null, 31, false],
        ];
    }
}
