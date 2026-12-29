<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\Carrier;

use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\Method;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Quote\Model\Quote\Item;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\ResultFactory;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Model\Carrier\Ingrid;
use Qliro\QliroOne\Model\Carrier\Unifaun;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\Link;
use Qliro\QliroOne\Model\Management\Quote as QuoteManagement;
use ReflectionClass;
use ReflectionProperty;

class QliroCarrierShippingPriceTest extends TestCase
{
    public static function shippingPrices(): array
    {
        $cases = [];
        foreach (['Unifaun' => Unifaun::class, 'Ingrid' => Ingrid::class] as $provider => $class) {
            foreach (['zero' => 0.0, 'positive' => 49.5, 'null' => null, 'missing link' => null] as $case => $amount) {
                $cases[$provider . ' ' . $case] = [$class, $provider, $amount, $case === 'missing link'];
            }
            foreach ([
                'initial free' => [null, 0.0, true],
                'initial positive' => [null, 49.5, true],
                'positive to free' => [49.5, 0.0, true],
                'unchanged free' => ['0.0000', 0.0, false],
                'unchanged positive' => ['49.5000', 49.5, false],
                'unchanged null' => [null, null, false],
            ] as $case => [$stored, $amount, $save]) {
                $cases[$provider . ' update ' . $case] = [$class, $provider, $amount, false, true, $stored, $save];
            }
            // 49 of the buyer's currency at 11 to one of the base currency
            $cases[$provider . ' in another currency'] = [$class, $provider, 49.0, false, false, null, false, 11.0];
        }
        return $cases;
    }

    #[DataProvider('shippingPrices')]
    public function testCollectRatesPreservesSuppliedAmount(
        string $class,
        string $provider,
        ?float $amount,
        bool $missingLink,
        bool $updateReceived = false,
        float|string|null $storedAmount = null,
        bool $save = false,
        float $currencyRate = 1.0
    ): void {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(true);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn(string $path) => str_ends_with($path, '/price') ? '999999999' : null
        );
        $qliroConfig = $this->createStub(Config::class);
        $qliroConfig->method('is' . $provider . 'Enabled')->willReturn(true);
        $otherProvider = $provider === 'Unifaun' ? 'Ingrid' : 'Unifaun';
        $qliroConfig->method('is' . $otherProvider . 'Enabled')->willReturn(false);

        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(5);
        $quote->method('getShippingAddress')->willReturn(
            $this->createStub(Address::class)
        );
        $item = $this->createStub(Item::class);
        $item->method('getQuote')->willReturn($quote);
        $item->setData('quote_id', 5);
        $linkRepository = $this->createMock(LinkRepositoryInterface::class);
        $lookup = $linkRepository->expects(self::exactly($updateReceived ? 2 : 1))->method('getByQuoteId')->with(5);
        if ($missingLink) {
            $lookup->willThrowException(new NoSuchEntityException());
        } elseif ($updateReceived) {
            $link = (new ReflectionClass(Link::class))->newInstanceWithoutConstructor();
            $setter = 'set' . $provider . 'ShippingAmount';
            $link->$setter($storedAmount);
            $lookup->willReturn($link);
        } else {
            $link = $this->createStub(LinkInterface::class);
            $link->method('get' . $provider . 'ShippingAmount')->willReturn($amount);
            $lookup->willReturn($link);
        }

        if ($updateReceived) {
            $linkRepository->expects($save ? self::once() : self::never())->method('save')->with($link);
            $management = (new ReflectionClass(QuoteManagement::class))->newInstanceWithoutConstructor();
            $management->setQuote($quote);
            foreach (['qliroConfig' => $qliroConfig, 'linkRepository' => $linkRepository] as $property => $value) {
                (new ReflectionProperty(QuoteManagement::class, $property))->setValue($management, $value);
            }
            $container = new DataObject(['shipping_price' => $amount, 'can_save_quote' => false]);
            $management->updateReceivedAmount($container, false);
        }

        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('round')->willReturnCallback(static fn($price) => round((float)$price, 2));
        $methodFactory = $this->createStub(MethodFactory::class);
        $methodFactory->method('create')->willReturn(new Method($currency));
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')->willReturn(new Result($this->createStub(StoreManagerInterface::class)));
        $carrier = new $class(
            $scopeConfig,
            $this->createStub(ErrorFactory::class),
            $this->createStub(LoggerInterface::class),
            $resultFactory,
            $methodFactory,
            $linkRepository,
            $this->createStub(CartRepositoryInterface::class),
            $qliroConfig
        );

        $baseCurrency = $this->createStub(Currency::class);
        $baseCurrency->method('getRate')->willReturn($currencyRate);
        $result = $carrier->collectRates(new RateRequest([
            'all_items' => [$item],
            'base_currency' => $baseCurrency,
            'package_currency' => $this->createStub(Currency::class),
        ]));

        self::assertInstanceOf(Result::class, $result);
        self::assertCount(1, $result->getAllRates());
        $rate = $result->getAllRates()[0];
        $expected = $currencyRate === 1.0 ? $amount ?? 999999999.0 : 4.4545;
        self::assertSame($expected, $rate->getPrice());
        self::assertEquals($expected, $rate->getCost());
        if ($updateReceived) {
            self::assertSame($save, $container->getData('can_save_quote'));
        }
    }
}
