<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\QliroOrder\Builder;

use Magento\Directory\Model\Currency;
use Magento\Framework\Event\ManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Shipping\Model\Config as ShippingConfig;
use Magento\Store\Model\Information;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as TaxHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Data\QliroOrderShippingMethodInterfaceFactory;
use Qliro\QliroOne\Api\Data\UpdateShippingMethodsResponseInterfaceFactory;
use Qliro\QliroOne\Api\ShippingMethodBrandResolverInterface;
use Qliro\QliroOne\Helper\Data as QliroHelper;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\Logger\Manager as LogManager;
use Qliro\QliroOne\Model\QliroOrder\Builder\ShippingMethodBuilder;
use Qliro\QliroOne\Model\QliroOrder\Builder\ShippingMethodsBuilder;
use Qliro\QliroOne\Model\QliroOrder\ShippingMethod;
use Qliro\QliroOne\Model\Notification\ShippingMethodsResponse;

class ShippingMethodsBuilderTaxTest extends TestCase
{
    #[DataProvider('shippingPrices')]
    public function testSelectedShippingRetainsItsTaxTotals(float $gross, float $net): void
    {
        $rate = $this->getMockBuilder(Rate::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $rate->setData(['code' => 'tablerate_bestway', 'price' => $gross]);

        // Keep Magento's flag handling, with the carrier request isolated from storage.
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['requestShippingRates', 'removeAllShippingRates', 'getGroupedAllShippingRates'])
            ->getMock();
        $address->setData([
            'country_id' => 'DK',
            'postcode' => '1050',
            'shipping_method' => 'tablerate_bestway',
            'shipping_amount' => $net,
            'shipping_incl_tax' => $gross,
            'shipping_tax_amount' => $gross - $net,
        ]);
        $address->expects(self::once())->method('requestShippingRates')->willReturnCallback(static function () use ($address, $gross) {
            $address->setShippingAmount($gross);
            return true;
        });
        $address->method('getGroupedAllShippingRates')->willReturn([[$rate]]);

        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getShippingAddress', 'collectTotals', 'getIsVirtual', 'getStoreId'])->getMock();
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->setQuoteCurrencyCode('DKK');
        $quote->expects(self::once())->method('collectTotals')->willReturnCallback(
            static function () use ($quote, $address, $gross, $net) {
                // Totals rate delivery first, then calculate shipping tax.
                $address->collectShippingRates();
                $address->setShippingAmount($net);
                $address->setShippingInclTax($gross);
                $address->setShippingTaxAmount($gross - $net);
                return $quote;
            }
        );

        $currency = $this->createMock(Currency::class);
        $currency->method('convert')->willReturnArgument(0);
        $store = $this->createMock(Store::class);
        $store->method('getBaseCurrency')->willReturn($currency);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $methodFactory = $this->createMock(QliroOrderShippingMethodInterfaceFactory::class);
        $methodFactory->method('create')->willReturnCallback(static fn() => new ShippingMethod());
        $helper = $this->createMock(QliroHelper::class);
        $helper->method('formatPrice')->willReturnCallback(
            static fn($price) => number_format((float)$price, 2, '.', '')
        );
        $taxHelper = $this->createMock(TaxHelper::class);
        $taxHelper->expects(self::never())->method('getShippingPrice');
        $methodBuilder = new ShippingMethodBuilder(
            $methodFactory,
            $taxHelper,
            $this->createMock(ShippingMethodBrandResolverInterface::class),
            $helper,
            $this->createMock(ManagerInterface::class)
        );
        $responseFactory = $this->createMock(UpdateShippingMethodsResponseInterfaceFactory::class);
        $responseFactory->method('create')->willReturnCallback(static fn() => new ShippingMethodsResponse());
        $builder = new ShippingMethodsBuilder(
            $responseFactory,
            $methodBuilder,
            $this->createMock(ManagerInterface::class),
            $storeManager,
            $this->createMock(Config::class),
            $this->createMock(LogManager::class),
            $this->createMock(Information::class),
            $this->createMock(ShippingConfig::class)
        );

        $methods = $builder->setQuote($quote)->create()->getAvailableShippingMethods();

        self::assertCount(1, $methods);
        self::assertSame(number_format($gross, 2, '.', ''), $methods[0]->getPriceIncVat());
        self::assertSame(number_format($net, 2, '.', ''), $methods[0]->getPriceExVat());
        self::assertSame($gross - $net, $address->getShippingTaxAmount());
        self::assertFalse($address->getCollectShippingRates());
    }

    public static function shippingPrices(): array
    {
        return [
            'DK 25 percent' => [59.0, 47.2],
            'larger taxable rate' => [495.0, 396.0],
            'zero tax' => [59.0, 59.0],
        ];
    }
}
