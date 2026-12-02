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
use Magento\Quote\Model\Quote\Item as QuoteItem;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Model\QliroOrder\HashResolver\IncrementIdHashResolver;

/**
 * @see \Qliro\QliroOne\Model\QliroOrder\HashResolver\IncrementIdHashResolver::resolveHash
 */
class IncrementIdHashResolverTest extends TestCase
{
    /** Options left by an earlier save would make this one rebuild a bundle at catalog prices */
    public function testABumpedReservationIsSavedWithoutRebuildingTheItems(): void
    {
        $item = $this->getMockBuilder(QuoteItem::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $item->setData('product_option', 'options');
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['reserveOrderId', 'getAllItems'])
            ->getMock();
        $quote->method('getAllItems')->willReturn([$item]);
        $quote->setReservedOrderId('100');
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
            function () use ($item, &$seen) {
                $seen = $item->hasData('product_option');
            }
        );

        self::assertSame('101', (new IncrementIdHashResolver($repository, $links))->resolveHash($quote));
        self::assertFalse($seen);
    }
}
