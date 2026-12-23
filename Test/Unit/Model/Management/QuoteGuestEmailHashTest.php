<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\Management;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Validator\EmailAddress;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteRepository\LoadHandler;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Client\MerchantInterface;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\Data\LinkInterfaceFactory;
use Qliro\QliroOne\Api\Data\QliroOrderCreateRequestInterface;
use Qliro\QliroOne\Api\Data\QliroOrderCustomerInterface;
use Qliro\QliroOne\Api\Data\QliroOrderItemInterface;
use Qliro\QliroOne\Api\Data\QliroOrderUpdateRequestInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Helper\Data as Helper;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\ContainerMapper;
use Qliro\QliroOne\Model\Fee;
use Qliro\QliroOne\Model\Logger\Manager as LogManager;
use Qliro\QliroOne\Model\Management\CountrySelect;
use Qliro\QliroOne\Model\Management\Quote as QuoteManagement;
use Qliro\QliroOne\Model\QliroOrder\Builder\CreateRequestBuilder;
use Qliro\QliroOne\Model\QliroOrder\Builder\UpdateRequestBuilder;
use Qliro\QliroOne\Model\QliroOrder\Converter\CustomerConverter;
use Qliro\QliroOne\Model\Quote\GuestEmail;
use Qliro\QliroOne\Service\General\LinkService;

/**
 * The link keeps what the Qliro order was created with, the email every later replacement is decided by.
 *
 * @see \Qliro\QliroOne\Model\Management\Quote::getLinkFromQuote
 */
class QuoteGuestEmailHashTest extends TestCase
{
    public function testAGuestOrderKeepsTheHashOfTheEmailItWasCreatedWith(): void
    {
        self::assertSame('keyed:buyer@example.com', $this->createdLinkHash(null, 'Buyer@Example.com'));
    }

    public function testALoggedInBuyerKeepsNone(): void
    {
        self::assertNull($this->createdLinkHash(7, 'buyer@example.com'));
    }

    public function testAnOrderCreatedWithoutAnEmailKeepsNone(): void
    {
        self::assertNull($this->createdLinkHash(null, null));
    }

    private function createdLinkHash(?int $customerId, ?string $requestEmail): ?string
    {
        $stored = 'not set';

        $link = $this->createMock(LinkInterface::class);
        $link->method('setGuestEmailHash')->willReturnCallback(function ($hash) use (&$stored, $link) {
            $stored = $hash;

            return $link;
        });

        $linkFactory = $this->createMock(LinkInterfaceFactory::class);
        $linkFactory->method('create')->willReturn($link);

        $linkRepository = $this->createMock(LinkRepositoryInterface::class);
        $linkRepository->method('getByQuoteId')->willThrowException(new NoSuchEntityException(__('No link.')));

        $customer = $this->createMock(QliroOrderCustomerInterface::class);
        $customer->method('getEmail')->willReturn($requestEmail);
        $request = $this->createMock(QliroOrderCreateRequestInterface::class);
        $request->method('getCustomerInformation')->willReturn($customer);
        $line = $this->createMock(QliroOrderItemInterface::class);
        $line->method('getType')->willReturn(QliroOrderItemInterface::TYPE_PRODUCT);
        $request->method('getOrderItems')->willReturn([$line]);
        $createRequestBuilder = $this->createMock(CreateRequestBuilder::class);
        $createRequestBuilder->method('setQuote')->willReturnSelf();
        $createRequestBuilder->method('create')->willReturn($request);

        $updateRequestBuilder = $this->createMock(UpdateRequestBuilder::class);
        $updateRequestBuilder->method('setQuote')->willReturnSelf();
        $updateRequestBuilder->method('create')->willReturn($this->createMock(QliroOrderUpdateRequestInterface::class));
        $containerMapper = $this->createMock(ContainerMapper::class);
        $containerMapper->method('toArray')->willReturn([]);

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(fn ($data) => 'keyed:' . $data);

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityId'])
            ->addMethods(['getCustomerId'])
            ->getMock();
        $quote->method('getEntityId')->willReturn(282629);
        $quote->method('getCustomerId')->willReturn($customerId);

        $management = new QuoteManagement(
            $this->createMock(Config::class),
            $this->createMock(LinkService::class),
            $this->createMock(MerchantInterface::class),
            $createRequestBuilder,
            $updateRequestBuilder,
            $this->createMock(CustomerConverter::class),
            $linkFactory,
            $linkRepository,
            $this->createMock(CartRepositoryInterface::class),
            $containerMapper,
            $this->createMock(LogManager::class),
            new Json(),
            $this->createMock(Fee::class),
            $this->createMock(Helper::class),
            $this->createMock(ManagerInterface::class),
            $this->createMock(LoadHandler::class),
            $this->createMock(CountrySelect::class),
            new GuestEmail(new EmailAddress(), $encryptor)
        );
        $management->setQuote($quote)->getLinkFromQuote();

        return $stored;
    }
}
