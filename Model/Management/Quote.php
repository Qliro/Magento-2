<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Management;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Qliro\QliroOne\Api\Client\MerchantInterface;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\Data\LinkInterfaceFactory;
use Qliro\QliroOne\Api\Data\QliroOrderCustomerInterface;
use Qliro\QliroOne\Api\Data\QliroOrderItemInterface;
use Qliro\QliroOne\Api\Data\CheckoutStatusInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\ContainerMapper;
use Qliro\QliroOne\Model\Fee;
use Qliro\QliroOne\Model\Logger\Manager as LogManager;
use Qliro\QliroOne\Model\Exception\QuoteValidatedException;
use Qliro\QliroOne\Model\Exception\NoOrderLinesException;
use Qliro\QliroOne\Model\Exception\TerminalException;
use Qliro\QliroOne\Model\Exception\UnsupportedQuoteException;
use Qliro\QliroOne\Model\Method\QliroOne;
use Qliro\QliroOne\Model\QliroOrder\Builder\CreateRequestBuilder;
use Qliro\QliroOne\Model\QliroOrder\Builder\UpdateRequestBuilder;
use Qliro\QliroOne\Model\QliroOrder\Converter\CustomerConverter;
use Qliro\QliroOne\Model\Management\CountrySelect;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Model\Quote as ModelQuote;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Quote\Model\QuoteRepository\LoadHandler;
use Qliro\QliroOne\Helper\Data as Helper;
use Qliro\QliroOne\Model\Quote\GuestEmail;
use Qliro\QliroOne\Service\General\LinkService;

/**
 * QliroOne management class
 */
class Quote extends AbstractManagement
{
    /**
     * Set while recalculateAndSaveOpenQuote() runs
     */
    private bool $addressMayBeIncomplete = false;

    /**
     * @var \Qliro\QliroOne\Model\Config
     */
    private $qliroConfig;

    /**
     * @var LinkService
     */
    private $linkService;

    /**
     * @var \Qliro\QliroOne\Api\Client\MerchantInterface
     */
    private $merchantApi;

    /**
     * @var \Qliro\QliroOne\Model\QliroOrder\Builder\CreateRequestBuilder
     */
    private $createRequestBuilder;

    /**
     * @var \Qliro\QliroOne\Api\Data\LinkInterfaceFactory
     */
    private $linkFactory;

    /**
     * @var \Qliro\QliroOne\Api\LinkRepositoryInterface
     */
    private $linkRepository;

    /**
     * @var \Magento\Quote\Api\CartRepositoryInterface
     */
    private $quoteRepository;

    /**
     * @var \Qliro\QliroOne\Model\ContainerMapper
     */
    private $containerMapper;

    /**
     * @var \Qliro\QliroOne\Model\Logger\Manager
     */
    private $logManager;

    /**
     * @var \Qliro\QliroOne\Model\QliroOrder\Builder\UpdateRequestBuilder
     */
    private $updateRequestBuilder;

    /**
     * @var \Magento\Framework\Serialize\Serializer\Json
     */
    private $json;

    /**
     * @var \Qliro\QliroOne\Model\QliroOrder\Converter\CustomerConverter
     */
    private $customerConverter;

    /**
     * @var \Qliro\QliroOne\Model\Fee
     */
    private $fee;

    /**
     * @var \Qliro\QliroOne\Helper\Data
     */
    private $helper;

    /**
     * @var \Magento\Framework\Event\ManagerInterface
     */
    private $eventManager;

    /**
     * @var LoadHandler
     */
    private LoadHandler $loadHandler;

    private CountrySelect $countrySelectManagement;

    private GuestEmail $guestEmail;

    /**
     * Inject dependencies
     * @param Config $qliroConfig
     * @param LinkService $merchantReferenceGenerator
     * @param MerchantInterface $merchantApi
     * @param CreateRequestBuilder $createRequestBuilder
     * @param UpdateRequestBuilder $updateRequestBuilder
     * @param CustomerConverter $customerConverter
     * @param LinkInterfaceFactory $linkFactory
     * @param LinkRepositoryInterface $linkRepository
     * @param CartRepositoryInterface $quoteRepository
     * @param ContainerMapper $containerMapper
     * @param LogManager $logManager
     * @param Json $json
     * @param Fee $fee
     * @param Helper $helper
     * @param ManagerInterface $eventManager,
     * @param LoadHandler $loadHandler
     * @param CountrySelect $countrySelectManagement
     * @param GuestEmail|null $guestEmail
     */
    public function __construct(
        Config $qliroConfig,
        LinkService $merchantReferenceGenerator,
        MerchantInterface $merchantApi,
        CreateRequestBuilder $createRequestBuilder,
        UpdateRequestBuilder $updateRequestBuilder,
        CustomerConverter $customerConverter,
        LinkInterfaceFactory $linkFactory,
        LinkRepositoryInterface $linkRepository,
        CartRepositoryInterface $quoteRepository,
        ContainerMapper $containerMapper,
        LogManager $logManager,
        Json $json,
        Fee $fee,
        Helper $helper,
        ManagerInterface $eventManager,
        LoadHandler $loadHandler,
        CountrySelect $countrySelectManagement,
        ?GuestEmail $guestEmail = null
    ) {
        $this->qliroConfig = $qliroConfig;
        $this->linkService = $merchantReferenceGenerator;
        $this->merchantApi = $merchantApi;
        $this->createRequestBuilder = $createRequestBuilder;
        $this->linkFactory = $linkFactory;
        $this->linkRepository = $linkRepository;
        $this->quoteRepository = $quoteRepository;
        $this->containerMapper = $containerMapper;
        $this->logManager = $logManager;
        $this->updateRequestBuilder = $updateRequestBuilder;
        $this->json = $json;
        $this->customerConverter = $customerConverter;
        $this->fee = $fee;
        $this->helper = $helper;
        $this->eventManager = $eventManager;
        $this->loadHandler = $loadHandler;
        $this->countrySelectManagement = $countrySelectManagement;
        // An optional constructor argument is never auto wired
        $this->guestEmail = $guestEmail ?? ObjectManager::getInstance()->get(GuestEmail::class);
    }

    /**
     * Recalculate and save the quote of a checkout that is still open
     *
     * The buyer is still filling in the address, so one with missing fields is not refused here.
     *
     * @throws \Exception
     */
    public function recalculateAndSaveOpenQuote(): void
    {
        $this->addressMayBeIncomplete = true;

        try {
            $this->recalculateAndSaveQuote();
        } finally {
            $this->addressMayBeIncomplete = false;
        }
    }

    /**
     * Recalculate the quote, its totals, it's addresses and shipping rates, then saving quote
     *
     * @throws \Exception
     */
    public function recalculateAndSaveQuote()
    {
        // Read once, so a save nested in an observer does not inherit it
        $addressMayBeIncomplete = $this->addressMayBeIncomplete;
        $this->addressMayBeIncomplete = false;

        $data['method'] = QliroOne::PAYMENT_METHOD_CHECKOUT_CODE;

        $quote = $this->getQuote();
        $customer = $quote->getCustomer();
        $shippingAddress = $quote->getShippingAddress();
        $billingAddress = $quote->getBillingAddress();

        if ($quote->isVirtual()) {
            $billingAddress->setPaymentMethod($data['method']);
        } else {
            $shippingAddress->setPaymentMethod($data['method']);
        }

        $billingAddress->save();

        if (!$quote->isVirtual()) {
            $shippingAddress->save();
        }

        $quote->assignCustomerWithAddressChange($customer, $billingAddress, $shippingAddress);
        $quote->setTotalsCollectedFlag(false);

        if (!$quote->isVirtual()) {
            if ($this->qliroConfig->isUnifaunEnabled($quote->getStoreId())) {
                $shippingAddress->setShippingMethod(
                    \Qliro\QliroOne\Model\Carrier\Unifaun::QLIRO_UNIFAUN_SHIPPING_CODE
                );
            }
            if ($this->qliroConfig->isIngridEnabled($quote->getStoreId())) {
                $shippingAddress->setShippingMethod(
                    \Qliro\QliroOne\Model\Carrier\Ingrid::QLIRO_INGRID_SHIPPING_CODE
                );
            }
            if(!$shippingAddress->hasData('item_qty')) {
                $shippingAddress->setData('item_qty', $quote->getItemsQty());//fix magento bug for shipping per item
            }

            $weight = $this->getQuoteItemsWeight();
            $shippingAddress->setWeight($weight);
            $shippingAddress->setFreeMethodWeight($weight);
            $shippingAddress->setCollectShippingRates(true)->collectShippingRates()->save();
        }

        $extensionAttributes = $quote->getExtensionAttributes();

        if (!empty($extensionAttributes)) {
            $shippingAssignments = $extensionAttributes->getShippingAssignments();

            if ($shippingAssignments) {
                foreach ($shippingAssignments as $assignment) {
                    $assignment->getShipping()->setMethod($shippingAddress->getShippingMethod());
                }
            }
        }
        $quote->collectTotals();

        $payment = $quote->getPayment();
        $payment->importData($data);

        $shippingAddress->save();

        $skipped = $addressMayBeIncomplete ? $this->skipTheAddressCheck($quote) : [];

        // Options left by an earlier save would make Magento rebuild a bundle at catalog prices
        foreach ($quote->getAllItems() as $item) {
            $item->unsetData('product_option');
        }

        try {
            $this->quoteRepository->save($quote);
        } finally {
            foreach ($skipped as $address) {
                $address->unsetData('should_ignore_validation');
            }
        }
    }

    /**
     * Since 2.4.9 the save validates a changed shipping address, and Qliro can have an address
     * before its name or mobile number. Placing the order still checks it in full.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return QuoteAddress[] The addresses the check was switched off on
     */
    private function skipTheAddressCheck($quote): array
    {
        $addresses = [$quote->getBillingAddress(), $quote->getShippingAddress()];

        foreach ($quote->getExtensionAttributes()?->getShippingAssignments() ?? [] as $assignment) {
            $addresses[] = $assignment->getShipping()->getAddress();
        }

        $skipped = [];

        foreach ($addresses as $address) {
            if (!$address instanceof QuoteAddress
                || in_array($address, $skipped, true)
                || $address->getShouldIgnoreValidation()
            ) {
                continue;
            }

            $address->setShouldIgnoreValidation(true);
            $skipped[] = $address;
        }

        return $skipped;
    }

    /**
     * Calculates the total weight of all applicable items in the quote.
     *
     * This method iterates through the quote's items to compute the combined
     * weight of items that contribute to the shipping weight.
     *
     * @return float The total calculated weight of the quote items.
     */
    public function getQuoteItemsWeight(): float
    {
        $quote = $this->getQuote();

        $computedWeight = 0.0;

        /** @var \Magento\Quote\Model\Quote\Item $item */
        foreach ($quote->getAllItems() as $item) {
            if ($item->getRowWeight() > 0) {
                $computedWeight = $computedWeight + floatval($item->getRowWeight());
            }
        }

        return $computedWeight;
    }

    /**
     * Get a link for the current quote
     *
     * @return \Qliro\QliroOne\Api\Data\LinkInterface
     * @throws \Magento\Framework\Exception\AlreadyExistsException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getLinkFromQuote()
    {
        $quote = $this->getQuote();
        $quoteId = $quote->getEntityId();

        try {
            $link = $this->linkRepository->getByQuoteId($quoteId);
            $this->logManager->debug('Link found for quote ' . $quoteId);
        } catch (NoSuchEntityException $exception) {
            $link = $this->createBlankLink((int) $quoteId);
        }

        $this->handleCountrySelect($link);

        if ($link->getQliroOrderId()) {
            $this->logManager->debug('Starting to update qliro order from quote ' . $quoteId);
            $this->update($link->getQliroOrderId());
            $this->logManager->debug('Updated qliro order from quote ' . $quoteId);

            // update() may deactivate the link if Qliro rejects the stored
            // qliro_order_id. Reload from DB and start fresh if it's gone.
            $link = $this->reloadLinkState($link);

            if (!$link->getIsActive()) {
                $this->logManager->debug(
                    sprintf(
                        'Link %d was deactivated during update (likely stale Qliro order); '
                        . 'creating new link for quote %d',
                        (int) $link->getId(),
                        $quoteId
                    )
                );
                $link = $this->createBlankLink((int) $quoteId);
            }
        }

        if (!$link->getQliroOrderId()) {
            $this->logManager->debug('Generating new qliro order reference' . $quoteId);
            $orderReference = $this->linkService->generateOrderReference($quote);
            $this->logManager->debug('Qliro order reference created: ' . $orderReference);
            $this->logManager->setMerchantReference($orderReference);

            $this->logManager->debug('Creating request for Qliro order reference: ' . $orderReference);
            $request = $this->createRequestBuilder->setQuote($quote)->create();
            $request->setMerchantReference($orderReference);
            $this->logManager->debug('Request for Qliro order reference created: ' . $orderReference);
            $this->refuseOrderWithoutLines($quote, $request->getOrderItems(), 'create');

            try {
                $this->logManager->debug('Sending request to create order ' . $orderReference);
                $orderId = $this->merchantApi->createOrder($request);
                $this->logManager->debug('Order created ' . $orderId);
            } catch (\Exception $exception) {
                $this->logManager->debug('Order creation failed: ' . $exception->getMessage());
                $this->refuseUnconfiguredCountry($exception, $request->getCountry());
                $orderId = null;
            }

            $hash = $this->generateUpdateHash($quote);
            $link->setQuoteSnapshot($hash);
            $customerInformation = $quote->getCustomerId() ? null : $request->getCustomerInformation();
            $link->setGuestEmailHash($this->guestEmail->hash($customerInformation ? $customerInformation->getEmail() : null));
            $link->setIsActive(true);
            $link->setReference($orderReference);
            $link->setQliroOrderId($orderId);
            $this->logManager->debug('Saving Link: ' . $link->getReference());
            $this->linkRepository->save($link);
        }

        return $link;
    }

    /**
     * Creates a new blank link for a given quote
     * Initializes the link with the remote IP, active status, and the provided quote ID
     *
     * @param int $quoteId The ID of the quote for which the link is created
     * @return LinkInterface The newly created blank link
     */
    private function createBlankLink(int $quoteId): LinkInterface
    {
        $this->logManager->debug('Creating new blank link for quote ' . $quoteId);
        /** @var LinkInterface $link */
        $link = $this->linkFactory->create();
        $link->setRemoteIp($this->helper->getRemoteIp());
        $link->setIsActive(true);
        $link->setQuoteId($quoteId);
        // Null, not the column's old default of 0: zero is a free delivery
        $link->setUnifaunShippingAmount(null);
        $link->setIngridShippingAmount(null);
        return $link;
    }

    /**
     * Reloads the state of the given link from the repository.
     * If the link does not have an ID or cannot be found, the original link is returned.
     *
     * @param LinkInterface $link The link to reload.
     * @return LinkInterface The reloaded link or the original link if it cannot be reloaded.
     */
    private function reloadLinkState(LinkInterface $link): LinkInterface
    {
        if (!$link->getId()) {
            return $link;
        }
        try {
            return $this->linkRepository->get($link->getId(), false);
        } catch (NoSuchEntityException $e) {
            return $link;
        }
    }

    /**
     * Update qliro order with information in quote
     *
     * @param int|null $orderId
     * @param bool $force
     */
    public function update($orderId, $force = false)
    {
        $this->logManager->setMark('UPDATE ORDER');

        try {
            $link = $this->linkRepository->getByQliroOrderId($orderId);
            $this->logManager->setMerchantReference($link->getReference());

            $isQliroOrderStatusEmpty = empty($link->getQliroOrderStatus());
            $isQliroOrderStatusInProcess = $link->getQliroOrderStatus() == CheckoutStatusInterface::STATUS_IN_PROCESS;

            if ($isQliroOrderStatusEmpty || $isQliroOrderStatusInProcess) {
                $this->logManager->debug('update qliro order');     // @todo: remove
                $quoteId = $link->getQuoteId();

                try {
                    /** @var \Magento\Quote\Model\Quote $quote */
                    $quote = $this->quoteRepository->get($quoteId);
                    $this->completeQuoteLoading($quote);

                    [$hash, $request] = $this->buildUpdateRequest($quote);
                    $this->refuseOrderWithoutLines($quote, $request->getOrderItems(), 'update');

                    $this->logManager->debug(
                        sprintf(
                            'order hash is %s',
                            $link->getQuoteSnapshot() === $hash ? 'same' : 'different'
                        )
                    );     // @todo: remove

                    if ($force || $this->canUpdateOrder($hash, $link)) {
                        $this->merchantApi->updateOrder($orderId, $request);
                        $link->setQuoteSnapshot($hash);
                        $this->linkRepository->save($link);
                        $this->logManager->debug(sprintf('updated order %s', $orderId));     // @todo: remove
                    }
                } catch (UnsupportedQuoteException $exception) {
                    throw $exception;
                } catch (\Exception $exception) {
                    $message = $exception->getMessage();
                    $isOrderCompletedError =
                        strpos($message, 'ORDER_COMPLETED') !== false
                        || strpos($message, 'already completed') !== false;

                    if ($isOrderCompletedError) {
                        $this->logManager->notice(
                            'Skipping QliroOne order update because the order is already completed',
                            [
                                'extra' => [
                                    'qliro_order_id' => $orderId,
                                    'quote_id' => $quoteId,
                                    'link_id' => $link ? $link->getId() : null,
                                ],
                            ]
                        );

                        if ($link && $link->getId()) {
                            $link->setQliroOrderStatus(CheckoutStatusInterface::STATUS_COMPLETED);
                            $link->setMessage('Qliro order already completed; merchant update skipped');
                            $this->linkRepository->save($link);
                        }

                        return;
                    }

                    if ($link && $link->getId()) {
                        $link->setIsActive(false);
                        $link->setMessage($message);
                        $this->linkRepository->save($link);
                    }
                    $this->logManager->critical(
                        $exception,
                        [
                            'extra' => [
                                'qliro_order_id' => $orderId,
                                'quote_id' => $quoteId,
                                'link_id' => $link ? $link->getId() : null
                            ],
                        ]
                    );
                }
            } else {
                $this->logManager->debug('Order update is skipped due to not suitable order status. Current order status: ' . $link->getQliroOrderStatus());
            }
        } catch (UnsupportedQuoteException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            $this->logManager->critical(
                $exception,
                [
                    'extra' => [
                        'qliro_order_id' => $orderId,
                    ],
                ]
            );
        } finally {
            $this->logManager->setMark(null);
        }
    }

    /**
     * Check if QliroOne order can be updated
     *
     * @param string $hash
     * @param \Qliro\QliroOne\Api\Data\LinkInterface $link
     * @return bool
     */
    private function canUpdateOrder($hash, LinkInterface $link)
    {
        return empty($this->getQuote()->getShippingAddress()->getShippingMethod()) || $link->getQuoteSnapshot() !== $hash;
    }

    /**
     * Generate a hash for quote content comparison
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return string
     */
    private function generateUpdateHash($quote)
    {
        return $this->buildUpdateRequest($quote)[0];
    }

    /**
     * Qliro refuses an order without product lines, so the call is not made. An empty cart sends the buyer to it
     *
     * @param ModelQuote $quote
     * @param array|null $orderItems
     * @param string $call create or update
     * @return void
     * @throws UnsupportedQuoteException
     */
    private function refuseOrderWithoutLines($quote, $orderItems, string $call): void
    {
        foreach ($orderItems ?: [] as $orderItem) {
            if (in_array(
                $orderItem->getType(),
                [QliroOrderItemInterface::TYPE_PRODUCT, QliroOrderItemInterface::TYPE_BUNDLE],
                true
            )) {
                return;
            }
        }

        $items = [];

        foreach ($quote->getAllItems() as $item) {
            $items[] = [
                'item_id' => $item->getId(),
                'sku' => $item->getSku(),
                'product_type' => $item->getProductType(),
                'qty' => $item->getQty(),
                'parent_item_id' => $item->getParentItemId(),
            ];
        }

        $this->logManager->warning(
            'Qliro order ' . $call . ' not sent, the request has no product lines',
            [
                'extra' => [
                    'quote_id' => $quote->getId(),
                    'reason' => $items
                        ? 'none of the quote items became an order line'
                        : 'the quote has no items',
                    'items' => $items,
                ],
            ]
        );

        if ($items) {
            throw new UnsupportedQuoteException(
                __('The products in your cart cannot be paid for with Qliro. Please choose another payment method.')
            );
        }

        throw new NoOrderLinesException(
            __('Your cart has nothing to pay for. Please check your cart and try again.')
        );
    }

    /**
     * Say so when Qliro has no payment method for the country the order was created for
     *
     * The country comes from the country selector and the currency from the store view, and
     * nothing pairs them, so a buyer switching country on a store view priced in another currency
     * asks Qliro for a combination the merchant has no methods for. The create is refused, the
     * link is saved without an order id, and every call after it fails on that missing id, which
     * is how thirty-two buyers in nine days got a checkout page with an empty widget and nothing
     * to read. The refusal is theirs to act on, so it is said in the widget's place.
     *
     * @param \Exception $exception
     * @param string|null $country
     * @return void
     * @throws UnsupportedQuoteException
     */
    private function refuseUnconfiguredCountry(\Exception $exception, $country): void
    {
        // Read from the chain rather than the message. Every API failure leaves `Service::call()`
        // as a TerminalException carrying Qliro's own error code, and the client wraps that in a
        // ClientException whose message is the same sentence for every refusal there is
        $code = null;

        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof TerminalException) {
                $code = $cause->getQliroErrorCode();

                break;
            }
        }

        if ($code !== 'PAYMENT_METHOD_NOT_CONFIGURED') {
            return;
        }

        throw new UnsupportedQuoteException(
            __('Qliro is not available for orders to %1 in this store. Please pick another country.', $country)
        );
    }

    /**
     * Build the update payload once and hash it
     *
     * Building it is what rates the quote: `UpdateRequestBuilder` collects the totals and asks
     * every carrier, and on a store whose carrier calls an external service that is a second or
     * more each time. Hashing the payload and then building it again to send doubled that for
     * every update, so the payload the hash was taken from is the one that goes out.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return array{0: string|null, 1: \Qliro\QliroOne\Api\Data\QliroOrderUpdateRequestInterface}
     */
    private function buildUpdateRequest($quote): array
    {
        $request = $this->updateRequestBuilder->setQuote($quote)->create();
        $data = $this->containerMapper->toArray($request);

        // Sorted for the hash only: sort() reindexes, and the log needs the keys to mask by them
        $sorted = $data;
        sort($sorted);

        try {
            $serializedData = $this->json->serialize($sorted);
        } catch (\InvalidArgumentException $exception) {
            $serializedData = null;
        }

        $hash = $serializedData ? md5($serializedData) : null;

        $this->logManager->debug(
            sprintf('generateUpdateHash: %s', $hash),
            // The array, not var_export of it: as text its keys are invisible to the redaction
            ['extra' => ['request' => $data]]
        );     // @todo: remove

        return [$hash, $request];
    }

    /**
     * Update customer with data from QliroOne frontend callback
     *
     * @param array $customerData
     * @return bool Whether anything from the payload was applied to the quote
     * @throws \Exception
     */
    public function updateCustomer($customerData)
    {
        /** @var \Qliro\QliroOne\Api\Data\QliroOrderCustomerInterface $qliroCustomer */
        $qliroCustomer = $this->containerMapper->fromArray($customerData, QliroOrderCustomerInterface::class);

        $applied = $this->customerConverter->convert($qliroCustomer, $this->getQuote());
        $this->recalculateAndSaveOpenQuote();

        return $applied;
    }

    /**
     * Update shipping price in quote
     * Return true in case shipping price was set, or false if the quote is virtual or update didn't happen
     *
     * @param float|null $price
     * @return bool
     * @throws \Exception
     */
    public function updateShippingPrice($price)
    {
        $refuseAfterValidation = $this->isOrderValidated();
        if (is_null($price)) {
            $this->logManager->debug(
                'AJAX:UPDATE_SHIPPING_PRICE: skip reason',
                [
                    'extra' => [
                        'message' => 'Price is empty',
                    ],
                ]
            );

            return false;
        }

        $quote = $this->getQuote();

        if ($quote->isVirtual()) {
            $this->logManager->debug(
                'AJAX:UPDATE_SHIPPING_PRICE: skip reason',
                [
                    'extra' => [
                        'message' => 'Virtual quote cant be used to set shipping data',
                    ],
                ]
            );

            return false;
        }

        // @codingStandardsIgnoreStart
        // phpcs:disable
        $container = new DataObject(
            [
                'shipping_price' => $price,
                'can_save_quote' => false,
                // So an observer of its own can see that the order is already validated. The
                // module can refuse its own writes below, but not one an observer makes directly
                'qliro_order_validated' => (bool)$refuseAfterValidation,
            ]
        );
        // @codingStandardsIgnoreEnd
        // phpcs:enable

        $this->eventManager->dispatch(
            'qliroone_shipping_price_update_before',
            [
                'quote' => $quote,
                'container' => $container,
            ]
        );
        $this->logManager->debug('Starting to update shipping price in Qliro quote ' . $quote->getId());
        $this->updateReceivedAmount($container, $refuseAfterValidation);

        if ($container->getCanSaveQuote()) {
            /*
             * Refused here and not by the caller. Whether this payload writes anything is only
             * known once the store's own observers have seen it, and a caller guessing at it
             * beforehand refused calls that write nothing, which is what put an error dialog in
             * front of a buyer whose delivery price had not moved at all. An integration that
             * carries the amount has already refused above, before writing it.
             */
            if ($refuseAfterValidation) {
                $this->logManager->debug(
                    'AJAX:UPDATE_SHIPPING_PRICE: refusing a write after Qliro validated the order',
                    ['extra' => ['quote_id' => $quote->getId()]]
                );

                throw new QuoteValidatedException(
                    __('Shipping price cannot be updated after validation. The quote is locked.')
                );
            }

            $this->recalculateAndSaveOpenQuote();
            $this->logManager->debug('Finished to update shipping price in Qliro quote ' . $quote->getId());

            return true;
        }

        return false;
    }

    /**
     * If freight amount comes from Qliro, it's Unifaun and that amount has to be stored for Carrier to pick up
     *
     * @param $container
     */
    public function updateReceivedAmount($container, $refuseAfterValidation = null)
    {
        $refuseAfterValidation = $refuseAfterValidation ?? $this->isOrderValidated();

        try {
            $quote = $this->getQuote();
            if ($this->qliroConfig->isUnifaunEnabled($quote->getStoreId())) {
                $link = $this->linkRepository->getByQuoteId($quote->getId());
                if (($link->getUnifaunShippingAmount() === null && $container->getData('shipping_price') !== null)
                    || $link->getUnifaunShippingAmount() != $container->getData('shipping_price')
                ) {
                    // Before the write, not after it: the amount is saved to the link here, and a
                    // refusal that came later left the link carrying a price the quote never took
                    $this->refuseAfterValidation($refuseAfterValidation);
                    $link->setUnifaunShippingAmount($container->getData('shipping_price'));
                    $this->linkRepository->save($link);
                    $container->setData('can_save_quote', true);
                }
            }
            if ($this->qliroConfig->isIngridEnabled($quote->getStoreId())) {
                $link = $this->linkRepository->getByQuoteId($quote->getId());
                if (($link->getIngridShippingAmount() === null && $container->getData('shipping_price') !== null)
                    || $link->getIngridShippingAmount() != $container->getData('shipping_price')
                ) {
                    $this->refuseAfterValidation($refuseAfterValidation);
                    $link->setIngridShippingAmount($container->getData('shipping_price'));
                    $this->linkRepository->save($link);
                    $container->setData('can_save_quote', true);
                }
            }
        } catch (QuoteValidatedException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
        }
    }

    /**
     * Whether Qliro has already validated the order this quote is being paid for
     *
     * Read here rather than taken from the caller, so the public interface keeps its signature
     * and every writer answers the same way.
     *
     * @return bool
     */
    private function isOrderValidated(): bool
    {
        try {
            return $this->linkRepository->getByQuoteId($this->getQuote()->getId())->getValidatedAt() !== null;
        } catch (\Exception $exception) {
            // No link yet, so nothing has been validated
            return false;
        }
    }

    /**
     * Refuse a write to a quote Qliro has already validated the order for
     *
     * @param bool $refuseAfterValidation
     * @return void
     * @throws QuoteValidatedException
     */
    private function refuseAfterValidation($refuseAfterValidation): void
    {
        if (!$refuseAfterValidation) {
            return;
        }

        throw new QuoteValidatedException(
            __('Shipping price cannot be updated after validation. The quote is locked.')
        );
    }

    /**
     * Update selected shipping method in quote
     * Return true in case shipping method was set, or false if the quote is virtual or method was not changed
     *
     * @param float $fee
     * @return bool
     * @throws \Exception
     */
    public function updateFee($fee)
    {
        try {
            //$this->fee->setQlirooneFeeInclTax($this->getQuote(), $fee);
            $this->recalculateAndSaveOpenQuote();
        } catch (\Exception $exception) {
            /*
             * The lookup is only here to name the order in the log, and it creates the Qliro
             * order when the quote has none, so it can refuse a country or a cart of its own.
             * Letting that refusal out would replace the failure being reported and turn a method
             * documented to return false into one that throws.
             */
            $orderId = null;

            try {
                $orderId = $this->getLinkFromQuote()->getOrderId();
            } catch (\Exception $lookupException) {
                $orderId = null;
            }

            $this->logManager->critical(
                $exception,
                [
                    'extra' => [
                        'qliro_order_id' => $orderId,
                    ],
                ]
            );

            return false;
        }

        return true;
    }

    /**
     * If quote was not active when loaded, it will be missing some necessary data such as Items.
     * In this case, we complete the loading here using the load handler.
     *
     * @param ModelQuote $quote
     * @return void
     */
    private function completeQuoteLoading(ModelQuote $quote): void
    {
        if ($quote->getIsActive()) {
            return;
        }

        $origActiveValue = $quote->getIsActive();
        $quote->setIsActive(true);
        $this->loadHandler->load($quote);
        $quote->setIsActive($origActiveValue);
    }

    /**
     * Handles country selector logic
     * If country selector is enabled, and customer has changed country,
     * we reset the Qliro order id so a new will be created
     *
     * @param LinkInterface $link
     * @return void
     */
    private function handleCountrySelect(LinkInterface $link): void
    {
        if (!$this->countrySelectManagement->isEnabled()) {
            return;
        }

        if ($this->countrySelectManagement->countryHasChanged()) {
            $link->setQliroOrderId(null);
            $this->linkRepository->save($link);
        }
    }
}
