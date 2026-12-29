<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\Order\Total;

use Magento\Framework\Event\Observer;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Item as CreditmemoItem;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Admin\CreditMemo\InvoiceFeeTotalValidatorInterface;
use Qliro\QliroOne\Model\Order\FeeAmounts;
use Qliro\QliroOne\Model\Order\Total\Creditmemo\Fee as CreditmemoFee;
use Qliro\QliroOne\Model\Order\Total\Creditmemo\TaxBefore;
use Qliro\QliroOne\Model\Order\Total\Invoice\Fee as InvoiceFee;
use Qliro\QliroOne\Observer\AddFeeToOrder;

/**
 * An order of 125.00 with 25.00 VAT and a fee of 50.00 with 10.00 VAT, at 0.5 of the base currency
 *
 * @see \Qliro\QliroOne\Model\Order\FeeAmounts
 */
class FeeTest extends TestCase
{
    private const FEE = ['PricePerItemIncVat' => 50.0, 'PricePerItemExVat' => 40.0, 'VatRate' => 0];

    public function testTheOrderGetsTheFeeInBothCurrenciesAndItsVat(): void
    {
        $order = $this->order([self::FEE]);
        $this->set($order, 125.0, 250.0, 25.0, 50.0);

        (new AddFeeToOrder())->execute(new Observer(['order' => $order]));

        self::assertSame([175.0, 350.0, 35.0, 70.0], $this->totals($order));
        self::assertTrue((new FeeAmounts())->isBookedInFull($order));
    }

    public function testAnOrderWithoutAFeeIsLeftAlone(): void
    {
        $order = $this->order([]);
        $this->set($order, 125.0, 250.0, 25.0, 50.0);

        (new AddFeeToOrder())->execute(new Observer(['order' => $order]));

        self::assertSame([125.0, 250.0, 25.0, 50.0], $this->totals($order));
        self::assertFalse((new FeeAmounts())->isBookedInFull($order));
    }

    /** Magento's tax total has put the VAT of the fee on an only invoice before the fee is collected */
    public function testAnOnlyInvoiceMatchesTheOrder(): void
    {
        $invoice = $this->invoice($this->order([self::FEE], true), true);
        $this->set($invoice, 135.0, 270.0, 35.0, 70.0);

        $this->collectInvoice($invoice);

        self::assertSame([175.0, 350.0, 35.0, 70.0], $this->totals($invoice));
    }

    public function testAFirstOfSeveralInvoicesCarriesTheWholeFee(): void
    {
        $invoice = $this->invoice($this->order([self::FEE], true), false);
        $this->set($invoice, 62.5, 125.0, 12.5, 25.0);

        $this->collectInvoice($invoice);

        self::assertSame([112.5, 225.0, 22.5, 45.0], $this->totals($invoice));
    }

    public function testALaterInvoiceHasNoFee(): void
    {
        $order = $this->order([self::FEE], true);
        $order->setTotalInvoiced(112.5);
        $invoice = $this->invoice($order, true);
        $this->set($invoice, 62.5, 125.0, 12.5, 25.0);

        $this->collectInvoice($invoice);

        self::assertSame([62.5, 125.0, 12.5, 25.0], $this->totals($invoice));
    }

    /** The order was totalled without the VAT and the base amount, its documents have to match it */
    public function testAnOlderOrderIsInvoicedAsItWasTotalled(): void
    {
        $invoice = $this->invoice($this->order([self::FEE]), true);
        $this->set($invoice, 125.0, 250.0, 25.0, 50.0);

        $this->collectInvoice($invoice);

        self::assertSame([175.0, 300.0, 25.0, 50.0], $this->totals($invoice));
    }

    public function testAFullRefundReturnsTheFeeOnce(): void
    {
        $memo = $this->memo($this->order([self::FEE], true), 25.0);
        // With the VAT of the fee, as Magento collects the last memo
        $this->set($memo, 135.0, 270.0, 35.0, 70.0);

        $this->collectMemo($memo, true, 125.0);

        self::assertSame([175.0, 350.0, 35.0, 70.0], $this->totals($memo));
    }

    /** The last goods with less shipping, say: the fee stays, and its VAT has to stay with it */
    public function testAMemoThatKeepsTheFeeKeepsItsVat(): void
    {
        $memo = $this->memo($this->order([self::FEE], true), 25.0);
        $this->set($memo, 135.0, 270.0, 35.0, 70.0);

        $this->collectMemo($memo, false, 125.0);

        self::assertSame([125.0, 250.0, 25.0, 50.0], $this->totals($memo));
    }

    public function testAMemoMagentoLeftWithoutTheFeeVatGetsAllOfIt(): void
    {
        $memo = $this->memo($this->order([self::FEE], true), 25.0);
        $this->set($memo, 125.0, 250.0, 25.0, 50.0);

        $this->collectMemo($memo, true, 125.0);

        self::assertSame([175.0, 350.0, 35.0, 70.0], $this->totals($memo));
    }

    /** The FPT tax of one of two units, which Magento keeps off the items */
    public function testTaxOfAnotherTotalIsNotTakenForTheFeeVat(): void
    {
        $memo = $this->memo($this->order([self::FEE], true), 12.5);
        $this->set($memo, 0.0, 0.0, 25.0, 50.0);
        (new TaxBefore())->collect($memo);
        $this->set($memo, 187.5, 375.0, 37.5, 75.0);

        $this->collectMemo($memo, false, 187.5);

        self::assertSame([187.5, 375.0, 37.5, 75.0], $this->totals($memo));
    }

    /** Magento caps the tax of a memo at what is left on the invoice */
    public function testLessTaxThanTheItemsHoldIsLeftAlone(): void
    {
        $memo = $this->memo($this->order([self::FEE], true), 25.0);
        $this->set($memo, 115.0, 230.0, 15.0, 30.0);

        $this->collectMemo($memo, false, 115.0);

        self::assertSame([115.0, 230.0, 15.0, 30.0], $this->totals($memo));
    }

    /** Beside a tax row that holds the VAT, the rows add up only with the fee without it */
    public function testTheFeeRowShowsThePriceTheOtherRowsLeave(): void
    {
        $booked = $this->order([self::FEE], true);
        $amounts = new FeeAmounts();

        self::assertSame(40.0, $amounts->shown(self::FEE, $booked, false));
        self::assertSame(50.0, $amounts->shown(self::FEE, $booked, true));
        self::assertSame(50.0, $amounts->shown(self::FEE, $this->order([self::FEE]), false));
        self::assertSame(29.0, $amounts->shown(['PricePerItemIncVat' => 29], $booked, false));
    }

    private function collectInvoice(Invoice $invoice): void
    {
        (new InvoiceFee())->collect($invoice);
    }

    private function collectMemo(Creditmemo $memo, bool $returnsTheFee, float $totalSeen): void
    {
        $validator = $this->createMock(InvoiceFeeTotalValidatorInterface::class);
        $validator->method('setCreditMemo')->willReturnSelf();
        $validator->expects(self::once())->method('validate')
            ->willReturnCallback(function () use ($memo, $returnsTheFee, $totalSeen): bool {
                self::assertSame($totalSeen, (float)$memo->getGrandTotal());

                return $returnsTheFee;
            });

        (new CreditmemoFee($validator))->collect($memo);
    }

    private function order(array $fees, bool $isBookedInFull = false): Order&MockObject
    {
        $info = ['qliroone_fees' => $fees, FeeAmounts::BOOKED_IN_FULL => $isBookedInFull];
        $payment = $this->createMock(Payment::class);
        $payment->method('getAdditionalInformation')->willReturnCallback(function ($key) use (&$info) {
            return $info[$key] ?? null;
        });
        $payment->method('setAdditionalInformation')->willReturnCallback(
            function ($key, $value) use (&$info, $payment) {
                $info[$key] = $value;

                return $payment;
            }
        );
        $order = $this->partial(Order::class, ['getPayment', 'getExtensionAttributes']);
        $order->method('getPayment')->willReturn($payment);
        $order->setBaseToOrderRate(0.5);

        return $order;
    }

    private function invoice(Order $order, bool $isLast): Invoice&MockObject
    {
        $invoice = $this->partial(Invoice::class, ['getOrder', 'isLast']);
        $invoice->method('getOrder')->willReturn($order);
        $invoice->method('isLast')->willReturn($isLast);

        return $invoice;
    }

    private function memo(Order $order, float $itemTax): Creditmemo&MockObject
    {
        $item = $this->partial(CreditmemoItem::class, []);
        $item->setTaxAmount($itemTax);
        $memo = $this->partial(Creditmemo::class, ['getOrder', 'getAllItems']);
        $memo->method('getOrder')->willReturn($order);
        $memo->method('getAllItems')->willReturn([$item]);

        return $memo;
    }

    private function partial(string $class, array $methods): MockObject
    {
        return $this->getMockBuilder($class)->disableOriginalConstructor()->onlyMethods($methods)->getMock();
    }

    private function set($document, float $total, float $baseTotal, float $tax, float $baseTax): void
    {
        $document->setGrandTotal($total);
        $document->setBaseGrandTotal($baseTotal);
        $document->setTaxAmount($tax);
        $document->setBaseTaxAmount($baseTax);
    }

    /**
     * @return float[]
     */
    private function totals($document): array
    {
        return [
            (float)$document->getGrandTotal(),
            (float)$document->getBaseGrandTotal(),
            (float)$document->getTaxAmount(),
            (float)$document->getBaseTaxAmount(),
        ];
    }
}
