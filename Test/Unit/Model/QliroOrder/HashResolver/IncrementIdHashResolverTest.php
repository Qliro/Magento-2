<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\QliroOrder\HashResolver;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Model\QliroOrder\HashResolver\IncrementIdHashResolver;

/**
 * @see \Qliro\QliroOne\Model\QliroOrder\HashResolver\IncrementIdHashResolver::resolveHash
 */
class IncrementIdHashResolverTest extends TestCase
{
    /** The save may rebuild a bundle's children at catalog prices, so it must collect the totals again */
    public function testABumpedReservationIsSavedWithFreshTotals(): void
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['reserveOrderId'])
            ->getMock();
        $quote->setReservedOrderId('100')->setTotalsCollectedFlag(true);
        $quote->method('reserveOrderId')->willReturnCallback(fn() => $quote->setReservedOrderId('101'));

        $links = $this->createMock(LinkRepositoryInterface::class);
        $links->method('getByReference')->willReturnCallback(function (string $reference) {
            if ($reference === '100') {
                return $this->createMock(LinkInterface::class);
            }
            throw new NoSuchEntityException();
        });

        $seen = null;
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->willReturnCallback(
            function () use ($quote, &$seen) {
                $seen = $quote->getTotalsCollectedFlag();
            }
        );

        self::assertSame('101', (new IncrementIdHashResolver($repository, $links))->resolveHash($quote));
        self::assertFalse($seen);
    }
}
