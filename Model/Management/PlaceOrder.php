<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Management;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Qliro\QliroOne\Api\Client\MerchantInterface;
use Qliro\QliroOne\Api\Client\OrderManagementInterface;
use Qliro\QliroOne\Api\Data\QliroOrderInterface;
use Qliro\QliroOne\Api\Data\QliroOrderItemInterface;
use Qliro\QliroOne\Api\Data\CheckoutStatusInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\ContainerMapper;
use Qliro\QliroOne\Model\Exception\OrderPlacementPendingException;
use Qliro\QliroOne\Model\Exception\OrderRefusedException;
use Qliro\QliroOne\Model\Logger\Manager as LogManager;
use Qliro\QliroOne\Model\Order\OrderPlacer;
use Qliro\QliroOne\Model\Order\OrganizationNumber;
use Qliro\QliroOne\Model\Order\StateStatus;
use Magento\Framework\App\ObjectManager;
use Qliro\QliroOne\Model\QliroOrder\DiscountLines;
use Qliro\QliroOne\Model\QliroOrder\Builder\OrderItemsBuilder;
use Qliro\QliroOne\Model\QliroOrder\LineDifferences;
use Qliro\QliroOne\Model\Order\PlacedOrderFinder;
use Qliro\QliroOne\Model\Order\QuoteCurrency;
use Qliro\QliroOne\Model\Order\ShippingProviderUpdate;
use Qliro\QliroOne\Model\QliroOrder\Converter\QuoteFromOrderConverter;
use Qliro\QliroOne\Model\QliroOrder\MerchantReference;
use Qliro\QliroOne\Model\QliroOrder\RoundingAdjustmentStamp;
use Qliro\QliroOne\Model\ResourceModel\Lock;
use Qliro\QliroOne\Model\Exception\TerminalException;
use Qliro\QliroOne\Model\Exception\FailToLockException;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Tax\Helper\Data as TaxHelper;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Observer\HoldOrderConfirmation;
use Qliro\QliroOne\Service\RecurringPayments\Data as RecurringDataService;

/**
 * QliroOne management class
 */
class PlaceOrder extends AbstractManagement
{
    /**
     * @var \Qliro\QliroOne\Model\Config
     */
    private $qliroConfig;

    /**
     * @var \Qliro\QliroOne\Api\Client\MerchantInterface
     */
    private $merchantApi;

    /**
     * @var \Qliro\QliroOne\Api\LinkRepositoryInterface
     */
    private $linkRepository;

    /**
     * @var \Magento\Quote\Api\CartRepositoryInterface
     */
    private $quoteRepository;

    /**
     * @var \Qliro\QliroOne\Model\Logger\Manager
     */
    private $logManager;

    /**
     * @var \Qliro\QliroOne\Model\QliroOrder\Converter\QuoteFromOrderConverter
     */
    private $quoteFromOrderConverter;

    /**
     * @var \Qliro\QliroOne\Model\Order\OrderPlacer
     */
    private $orderPlacer;

    /**
     * @var \Qliro\QliroOne\Model\ResourceModel\Lock
     */
    private $lock;

    /**
     * @var \Magento\Sales\Api\OrderRepositoryInterface
     */
    private $orderRepository;

    /**
     * @var \Magento\Sales\Model\Order\Email\Sender\OrderSender
     */
    private $orderSender;
    /**
     * @var Quote
     */
    private $quoteManagement;
    /**
     * @var Payment
     */
    private $paymentManagement;

    /**
     * @var \Qliro\QliroOne\Service\RecurringPayments\Data
     */
    private $recurringDataService;

    /**
     * @var \Qliro\QliroOne\Model\Order\OrganizationNumber
     */
    private $organizationNumber;

    /**
     * @var \Qliro\QliroOne\Model\QliroOrder\RoundingAdjustmentStamp|null
     */
    private ?RoundingAdjustmentStamp $roundingAdjustmentStamp;

    /**
     * @var \Qliro\QliroOne\Model\Order\PlacedOrderFinder|null
     */
    private ?PlacedOrderFinder $placedOrderFinder;

    /**
     * @var DiscountLines
     */
    private DiscountLines $discountLines;

    /**
     * @var OrderItemsBuilder|null
     */
    private ?OrderItemsBuilder $orderItemsBuilder;

    /**
     * @var LineDifferences|null
     */
    private ?LineDifferences $lineDifferences;

    /**
     * @var QuoteCurrency|null
     */
    private ?QuoteCurrency $quoteCurrency;

    /**
     * @var StateStatus
     */
    private StateStatus $stateStatus;

    /**
     * @var MerchantReference
     */
    private MerchantReference $merchantReference;

    /**
     * @var ShippingProviderUpdate|null
     */
    private ?ShippingProviderUpdate $shippingProviderUpdate;

    /**
     * @var TaxHelper|null
     */
    private ?TaxHelper $taxHelper;

    /**
     * Inject dependencies
     *
     * @param Config $qliroConfig
     * @param MerchantInterface $merchantApi
     * @param OrderManagementInterface $orderManagementApi Unused since MerchantReference sends the reference, kept for the signature
     * @param QuoteFromOrderConverter $quoteFromOrderConverter
     * @param LinkRepositoryInterface $linkRepository
     * @param CartRepositoryInterface $quoteRepository
     * @param OrderRepositoryInterface $orderRepository
     * @param ContainerMapper $containerMapper Unused since MerchantReference sends the reference, kept for the signature
     * @param LogManager $logManager
     * @param OrderPlacer $orderPlacer
     * @param Lock $lock
     * @param OrderSender $orderSender
     * @param Quote $quoteManagement
     * @param Payment $paymentManagement
     * @param RecurringDataService $recurringDataService
     * @param OrganizationNumber $organizationNumber
     * @param RoundingAdjustmentStamp|null $roundingAdjustmentStamp
     * @param PlacedOrderFinder|null $placedOrderFinder
     * @param DiscountLines|null $discountLines
     * @param OrderItemsBuilder|null $orderItemsBuilder
     * @param LineDifferences|null $lineDifferences
     * @param QuoteCurrency|null $quoteCurrency
     * @param StateStatus|null $stateStatus
     * @param MerchantReference|null $merchantReference
     * @param ShippingProviderUpdate|null $shippingProviderUpdate
     * @param TaxHelper|null $taxHelper
     */
    // @phpstan-ignore constructor.unusedParameter, constructor.unusedParameter (kept for the signature)
    public function __construct(
        Config $qliroConfig,
        MerchantInterface $merchantApi,
        OrderManagementInterface $orderManagementApi,
        QuoteFromOrderConverter $quoteFromOrderConverter,
        LinkRepositoryInterface $linkRepository,
        CartRepositoryInterface $quoteRepository,
        OrderRepositoryInterface $orderRepository,
        ContainerMapper $containerMapper,
        LogManager $logManager,
        OrderPlacer $orderPlacer,
        Lock $lock,
        OrderSender $orderSender,
        Quote $quoteManagement,
        Payment $paymentManagement,
        RecurringDataService $recurringDataService,
        OrganizationNumber $organizationNumber,
        ?RoundingAdjustmentStamp $roundingAdjustmentStamp = null,
        ?PlacedOrderFinder $placedOrderFinder = null,
        ?DiscountLines $discountLines = null,
        ?OrderItemsBuilder $orderItemsBuilder = null,
        ?LineDifferences $lineDifferences = null,
        ?QuoteCurrency $quoteCurrency = null,
        ?StateStatus $stateStatus = null,
        ?MerchantReference $merchantReference = null,
        ?ShippingProviderUpdate $shippingProviderUpdate = null,
        ?TaxHelper $taxHelper = null
    ) {
        $this->qliroConfig = $qliroConfig;
        $this->merchantApi = $merchantApi;
        $this->linkRepository = $linkRepository;
        $this->quoteRepository = $quoteRepository;
        $this->logManager = $logManager;
        $this->quoteFromOrderConverter = $quoteFromOrderConverter;
        $this->orderPlacer = $orderPlacer;
        $this->lock = $lock;
        $this->orderRepository = $orderRepository;
        $this->orderSender = $orderSender;
        $this->quoteManagement = $quoteManagement;
        $this->paymentManagement = $paymentManagement;
        $this->recurringDataService = $recurringDataService;
        $this->organizationNumber = $organizationNumber;
        // Optional so a store constructing this class with the old signature keeps working
        $this->roundingAdjustmentStamp = $roundingAdjustmentStamp;
        $this->placedOrderFinder = $placedOrderFinder;
        $this->discountLines = $discountLines ?? ObjectManager::getInstance()->get(DiscountLines::class);
        // Taken from the object manager on first use when not passed
        $this->orderItemsBuilder = $orderItemsBuilder;
        $this->lineDifferences = $lineDifferences;
        $this->quoteCurrency = $quoteCurrency;
        $this->stateStatus = $stateStatus ?? ObjectManager::getInstance()->get(StateStatus::class);
        $this->merchantReference = $merchantReference
            ?? ObjectManager::getInstance()->get(MerchantReference::class);
        $this->shippingProviderUpdate = $shippingProviderUpdate;
        $this->taxHelper = $taxHelper;
    }

    /**
     * Poll for Magento order placement and return order increment ID if successful
     *
     * @return \Magento\Sales\Model\Order
     * @throws TerminalException
     */
    public function poll()
    {
        $quoteId = $this->getQuote()->getId();
        $this->logManager->debug('Starting to place order for quote id: ' . $quoteId);

        try {
            $link = $this->linkRepository->getByQuoteId($quoteId);
            $orderId = $link->getOrderId();
            $qliroOrderId = $link->getQliroOrderId();
            $this->logManager->debug('Found link, Qliro order id: ' . $qliroOrderId . ' order id: ' . $orderId . ' quote id: ' . $quoteId);
            $this->logManager->setMerchantReference($link->getReference());

            if (empty($orderId) && empty($qliroOrderId)) {
                throw new NoSuchEntityException(__('Quote %1 has no Qliro order', $quoteId));
            }

            if (empty($orderId)) {
                // Only the process that took the lock may release it. The status check below
                // throws before the lock is taken, and releasing one we never held freed the
                // lock of whoever was placing the order at that moment
                $holdsLock = false;

                try {
                    $this->logManager->debug('Order id is empty: ' . $orderId . ' sending request to Qliro to get order: ' . $qliroOrderId);
                    // The pending page polls until the order exists, so this answer is worth
                    // waiting for rather than cutting short
                    $responseContainer = $this->merchantApi->getOrder(
                        (int)$qliroOrderId,
                        Config::API_PROFILE_BACKGROUND
                    );

                    if ($responseContainer->getCustomerCheckoutStatus() == CheckoutStatusInterface::STATUS_IN_PROCESS) {
                        throw new OrderPlacementPendingException(
                            (string) __('QliroOne order status is "InProcess" and order cannot be placed.')
                        );
                    }
                    $this->logManager->debug('Starting to lock Qliro order id: ' . $qliroOrderId);
                    if (!$this->lock->lock($qliroOrderId)) {
                        $this->logManager->debug('Lock failed for order id: ' . $qliroOrderId);
                        throw new FailToLockException((string) __('Failed to aquire lock when placing order'));
                    }
                    $holdsLock = true;

                    $this->prepareQuoteRecurringInfo();
                    $order = $this->execute($responseContainer);
                    $this->handlePlacedOrderRecurringInfo($order, $responseContainer->getCustomer()->getPersonalNumber());

                    $this->lock->unlock($qliroOrderId);
                    $holdsLock = false;

                } catch (FailToLockException $exception) {
                    /*
                     * The lock belongs to whoever is placing this order right now, and that is the
                     * callback from Qliro: it takes the lock before the browser starts polling and
                     * holds it for the seconds the placement takes. The poller losing the race is
                     * the designed outcome, `Controller\Qliro\Ajax\PollPending` answers PENDING on
                     * it and the buyer's page polls again, so a debug line is the whole story.
                     * The catch itself has to stay: without it the exception reaches the general
                     * catch below, which releases the lock, and the loser would free the winner's.
                     */
                    $this->logManager->debug(
                        'Order placement is already in progress for Qliro order id: ' . $qliroOrderId,
                        [
                            'extra' => [
                                'quote_id' => $quoteId,
                                'qliro_order_id' => $qliroOrderId,
                            ],
                        ]
                    );

                    throw $exception;
                } catch (OrderPlacementPendingException $exception) {
                    // Qliro still reports the checkout as in process, so there is nothing to place
                    // yet and the browser is told to ask again. Expected, like the lock race above
                    $this->logManager->debug(
                        'Qliro order is still in process, nothing to place yet: ' . $qliroOrderId,
                        [
                            'extra' => [
                                'quote_id' => $quoteId,
                                'qliro_order_id' => $qliroOrderId,
                            ],
                        ]
                    );
                    if ($holdsLock) {
                        $this->lock->unlock($qliroOrderId);
                    }

                    throw $exception;
                } catch (\Throwable $exception) {
                    // Throwable, so a PHP error does not leave the lock held for its full expiry
                    if (!$this->isRefusal($exception)) {
                        $this->logManager->critical(
                            $exception,
                            [
                                'extra' => [
                                    'quote_id' => $quoteId,
                                    'qliro_order_id' => $qliroOrderId,
                                ],
                            ]
                        );
                    }
                    if ($holdsLock) {
                        $this->lock->unlock($qliroOrderId);
                    }

                    throw new TerminalException('Order placement failed', (int) $exception->getCode(), $exception);
                }
            } else {
                $order = $this->orderRepository->get($orderId);
            }
        } catch (FailToLockException | OrderPlacementPendingException $exception) {
            // Both mean the order is on its way and the browser should ask again, which is what
            // PollPending answers on them, so neither is a critical. Wrapped rather than rethrown
            // because PollPending reads the previous of a TerminalException to tell them apart
            throw new TerminalException(
                'Order placement is already in progress',
                $exception->getCode(),
                $exception
            );
        } catch (NoSuchEntityException $exception) {
            $this->logManager->critical(
                $exception,
                [
                    'extra' => [
                        'quote_id' => $quoteId,
                        'order_id' => $orderId ?? null,
                        'qliro_order_id' => $qliroOrderId ?? null,
                    ],
                ]
            );
            throw new TerminalException('Failed to link current session with Qliro One order', (int) $exception->getCode(), $exception);
        } catch (\Exception $exception) {
            if (!$this->isRefusal($exception)) {
                $this->logManager->critical(
                    $exception,
                    [
                        'extra' => [
                            'quote_id' => $quoteId,
                            'order_id' => $orderId ?? null,
                            'qliro_order_id' => $qliroOrderId ?? null,
                        ],
                    ]
                );
            }

            throw new TerminalException('Something went wrong during order placement polling', (int) $exception->getCode(), $exception);
        }

        return $order;
    }

    /**
     * Whether Qliro refused the purchase, which execute() has logged already
     *
     * @param \Throwable $exception
     * @return bool
     */
    private function isRefusal(\Throwable $exception): bool
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof OrderRefusedException) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get a QliroOne order, update the quote, then place Magento order
     * If placeOrder is successful, it returns the Magento Order
     * If an error occurs it returns null
     * If it's not possible to aquire lock, it returns false
     *
     * @param \Qliro\QliroOne\Api\Data\QliroOrderInterface $qliroOrder
     * @param string $state
     * @return \Magento\Sales\Model\Order
     * @throws TerminalException
     * @todo May require doing something upon $this->applyQliroOrderStatus($orderId) returning false
     */
    public function execute(QliroOrderInterface $qliroOrder, $state = Order::STATE_PENDING_PAYMENT)
    {
        $qliroOrderId = $qliroOrder->getOrderId();

        $this->logManager->setMark('PLACE ORDER');
        $order = null; // Placeholder, this method may never return null as an order

        try {
            $link = $this->linkRepository->getByQliroOrderId($qliroOrderId);

            /**
             * Persist the latest Qliro checkout status as early as possible.
             *
             * applyQliroOrderStatus() reads qliro_order_status from the saved link,
             * not from the live $qliroOrder object. Without persisting it here,
             * Magento may still act on a stale status (for example InProcess)
             * even though the fetched Qliro order is already Completed.
             */
            if ($link->getQliroOrderStatus() !== $qliroOrder->getCustomerCheckoutStatus()) {
                $link->setQliroOrderStatus($qliroOrder->getCustomerCheckoutStatus());
                $this->linkRepository->save($link);
            }

            try {
                if ($orderId = $link->getOrderId()) {
                    $this->logManager->debug(
                        'Order is already created, skipping',
                        [
                            'extra' => [
                                'qliro_order' => $qliroOrderId,
                                'quote_id' => $this->getQuote()->getId(),
                                'order_id' => $orderId,
                            ],
                        ]
                    );

                    $order = $this->orderRepository->get($orderId);
                } else {
                    $this->setQuote($this->quoteRepository->get($link->getQuoteId()));
                    // Before anything saves it: the order is placed in the currency the buyer paid
                    $this->quoteCurrency?->pin($this->getQuote());

                    $order = $this->placedOrderFinder?->find((int)$link->getQuoteId(), (string)$qliroOrderId);

                    if ($order) {
                        // Canceled, shipped or invoiced while it had no link, and not ours to take back.
                        // Linking it would set it to pending payment and then to new
                        $adoptable = [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT, Order::STATE_HOLDED];

                        if (!in_array($order->getState(), $adoptable, true)) {
                            throw new LocalizedException(__(
                                'Order %1 placed for this Qliro order is already %2, it is not placed again',
                                $order->getIncrementId(),
                                $order->getState()
                            ));
                        }

                        // An earlier attempt committed the order and failed after it
                        $this->logManager->notice(
                            'Order was already placed from the quote, linking it',
                            [
                                'extra' => [
                                    'qliro_order' => $qliroOrderId,
                                    'quote_id' => $this->getQuote()->getId(),
                                    'order_id' => $order->getId(),
                                ],
                            ]
                        );
                        // Held once already, the merchant may have released it since
                        $heldBefore = $order->getPayment()?->getAdditionalInformation(
                            Config::QLIROONE_ADDITIONAL_INFO_LINES_DIFFER
                        );
                        $lineDifferences = $heldBefore ? [] : $this->compareLines($qliroOrder);
                    } elseif ($qliroOrder->getCustomerCheckoutStatus() === CheckoutStatusInterface::STATUS_REFUSED) {
                        throw new OrderRefusedException(__('Qliro refused the purchase, no order is placed'));
                    } else {
                        $order = $this->placeFromQuote($link, $qliroOrder, $lineDifferences);
                    }

                    $this->organizationNumber->apply($order, $qliroOrder);
                    $this->logManager->debug('Finished to place order from quote: ' . $this->getQuote()->getId() . ' Order ID: ' . $order->getId());
                    $orderId = $order->getId();

                    // Before the link gets the order id: a retry only finishes an order whose
                    // link has none, and without this transaction a cancel never reaches Qliro
                    $this->paymentManagement->createPaymentTransaction($order, $qliroOrder, $state);

                    if ($lineDifferences) {
                        $this->holdForLineDifferences($order, $lineDifferences);
                    }

                    /**
                     * Save the latest Qliro status together with the order id.
                     * This removes the race where the order is placed based on a fetched
                     * Completed Qliro order, but the link still contains an older status.
                     */
                    $link->setQliroOrderStatus($qliroOrder->getCustomerCheckoutStatus());
                    $link->setOrderId($orderId);
                    $this->linkRepository->save($link);

                    $this->logManager->debug(
                        'Order placed successfully',
                        [
                            'extra' => [
                                'qliro_order' => $qliroOrderId,
                                'quote_id' => $this->getQuote()->getId(),
                                'order_id' => $orderId,
                            ],
                        ]
                    );

                    $link->setMessage(sprintf('Created order %s', $order->getIncrementId()));
                    $this->linkRepository->save($link);
                }

                $this->applyQliroOrderStatus($order, $link);
            } catch (OrderRefusedException $exception) {
                // The link stays, so opening the checkout again replaces the refused Qliro order
                $this->logManager->notice($exception->getMessage(), ['extra' => ['qliro_order_id' => $qliroOrderId]]);
                $link->setMessage($exception->getMessage());
                $this->linkRepository->save($link);

                throw $exception;
            } catch (\Exception $exception) {
                $this->logManager->debug('Failed to place order from quote: ' . $this->getQuote()->getId() . PHP_EOL . $exception->getMessage());
                // The link stays active, so Qliro's next callback or the buyer's next poll tries
                // again. An inactive link leaves the paid Qliro order out of everyone's reach
                $link->setMessage($exception->getMessage());
                $this->linkRepository->save($link);

                $this->logManager->critical(
                    $exception,
                    [
                        'extra' => [
                            'qliro_order_id' => $qliroOrderId,
                            'quote_id' => $link->getQuoteId(),
                        ],
                    ]
                );

                throw $exception;
            }
        } catch (OrderRefusedException $exception) {
            throw new TerminalException($exception->getMessage(), 0, $exception);
        } catch (\Exception $exception) {
            $this->logManager->critical(
                $exception,
                [
                    'extra' => [
                        'qliro_order_id' => $qliroOrderId,
                    ],
                ]
            );

            throw new TerminalException($exception->getMessage(), (int) $exception->getCode(), $exception);
        } finally {
            $this->logManager->setMark(null);
        }

        return $order;
    }

    /**
     * Put the shipping provider update Qliro sent before the order existed on the order
     *
     * @param Order $order
     * @param LinkInterface $link
     * @return bool Whether one was kept, drop it once the order is saved
     */
    private function applyStoredShippingUpdate(Order $order, LinkInterface $link): bool
    {
        // Only the statuses saved below. A refused order is canceled, it ships nothing
        $saved = [CheckoutStatusInterface::STATUS_COMPLETED, CheckoutStatusInterface::STATUS_ONHOLD];
        if (!in_array($link->getQliroOrderStatus(), $saved, true) || $order->getState() === Order::STATE_CANCELED) {
            return false;
        }

        try {
            return $this->shippingProviderUpdate()->applyStored($order, (int)$link->getId());
        } catch (\Throwable $exception) {
            // The order is placed, a missing shipping description does not undo it
            $this->logManager->critical(
                'Could not apply the stored Shipping Provider Update: ' . $exception->getMessage(),
                ['extra' => ['order_id' => $order->getId(), 'link_id' => $link->getId()]]
            );

            return false;
        }
    }

    /**
     * @return ShippingProviderUpdate
     */
    private function shippingProviderUpdate(): ShippingProviderUpdate
    {
        // Optional so a store constructing this class with the old signature keeps working
        return $this->shippingProviderUpdate ??= ObjectManager::getInstance()->get(ShippingProviderUpdate::class);
    }

    /**
     * @param LinkInterface $link
     * @return void
     */
    private function discardStoredShippingUpdate(LinkInterface $link): void
    {
        try {
            $this->shippingProviderUpdate()->discard((int)$link->getId());
            $this->logManager->info('Saved the order with the Shipping Provider Update stored before placement');
        } catch (\Throwable $exception) {
            // Applying it again on the next push changes nothing
            $this->logManager->critical('Could not drop the stored Shipping Provider Update: ' . $exception->getMessage());
        }
    }

    /**
     * Bring the quote in line with the Qliro order and place the Magento order from it
     *
     * @param LinkInterface $link
     * @param QliroOrderInterface $qliroOrder
     * @param array|null $lineDifferences Set to the lines that differ, see compareLines()
     * @return Order
     * @throws \Exception
     */
    private function placeFromQuote(
        LinkInterface $link,
        QliroOrderInterface $qliroOrder,
        ?array &$lineDifferences = null
    ): Order {
        $this->logManager->debug(
            'Placing order',
            [
                'extra' => [
                    'qliro_order' => $qliroOrder->getOrderId(),
                    'quote_id' => $this->getQuote()->getId(),
                ],
            ]
        );

        // The delivery Qliro charged for, not the one the quote's last update left
        $this->quoteFromOrderConverter->convert($qliroOrder, $this->getQuote(), true);
        $this->addAdditionalInfoToQuote(
            $link,
            $qliroOrder->getPaymentMethod(),
            $qliroOrder->getOrderItems() ?? []
        );
        $this->recordReservedDiscount($qliroOrder);
        $this->addAdditionalShippingInfoToQuote($qliroOrder);
        $this->takeTheShippingPriceFromQliro($link, $qliroOrder);
        $this->quoteManagement->setQuote($this->getQuote())->recalculateAndSaveQuote();
        $this->logShippingMismatch($qliroOrder);
        // Placing loads the quote just saved again, so the order holds these lines
        $lineDifferences = $this->compareLines($qliroOrder);

        $this->logManager->debug('Starting to place order from quote: ' . $this->getQuote()->getId());

        return $this->orderPlacer->place($this->getQuote());
    }

    /**
     * With Unifaun and Ingrid the link holds the price the browser sent, the order gets Qliro's own
     *
     * @param LinkInterface $link
     * @param QliroOrderInterface $qliroOrder
     * @return void
     */
    private function takeTheShippingPriceFromQliro(LinkInterface $link, QliroOrderInterface $qliroOrder): void
    {
        $storeId = $this->getQuote()->getStoreId();
        $isUnifaun = $this->qliroConfig->isUnifaunEnabled($storeId);

        if ($this->getQuote()->isVirtual() || (!$isUnifaun && !$this->qliroConfig->isIngridEnabled($storeId))) {
            return;
        }

        $this->taxHelper ??= ObjectManager::getInstance()->get(TaxHelper::class);
        $includesTax = $this->taxHelper->shippingPriceIncludesTax($storeId);
        $price = null;

        foreach ((array)$qliroOrder->getOrderItems() as $item) {
            if ($item->getType() === QliroOrderItemInterface::TYPE_SHIPPING) {
                $price += (float)$item->getQuantity()
                    * (float)($includesTax ? $item->getPricePerItemIncVat() : $item->getPricePerItemExVat());
            }
        }

        $kept = $isUnifaun ? $link->getUnifaunShippingAmount() : $link->getIngridShippingAmount();

        if ($price === null || ($kept !== null && abs((float)$kept - $price) < 0.005)) {
            return;
        }

        $this->logManager->notice(
            'The delivery price of the cart is not the one Qliro charges, the order gets the one of Qliro',
            ['extra' => ['quote_id' => $link->getQuoteId(), 'cart_price' => $kept, 'qliro_price' => $price]]
        );

        if ($isUnifaun) {
            $link->setUnifaunShippingAmount($price);
        }

        if ($this->qliroConfig->isIngridEnabled($storeId)) {
            $link->setIngridShippingAmount($price);
        }

        $this->linkRepository->save($link);
    }

    /**
     * Compare the lines of the recalculated quote with those Qliro reserved, as the validate callback does
     *
     * @param QliroOrderInterface $qliroOrder
     * @return array[] The lines that differ, see LineDifferences::between()
     */
    private function compareLines(QliroOrderInterface $qliroOrder): array
    {
        $context = ['qliro_order_id' => $qliroOrder->getOrderId(), 'quote_id' => $this->getQuote()->getId()];

        try {
            $this->orderItemsBuilder ??= ObjectManager::getInstance()->get(OrderItemsBuilder::class);
            $this->lineDifferences ??= ObjectManager::getInstance()->get(LineDifferences::class);
            $qliroLines = $qliroOrder->getOrderItems() ?? [];

            $cartLines = $this->orderItemsBuilder->setQuote($this->getQuote())->create();

            // Nothing to compare, as in the validate callback
            if (!$qliroLines || !$cartLines) {
                $this->logManager->notice('The order lines are not compared, one side has none', ['extra' => $context]);

                return [];
            }

            $differences = $this->lineDifferences->between($cartLines, $qliroLines);
        } catch (\Throwable $exception) {
            // The order is paid, a check that cannot run does not stop it
            $this->logManager->critical(
                'Could not compare the order lines with the Qliro order: ' . $exception->getMessage(),
                ['extra' => $context]
            );

            return [];
        }

        if ($differences) {
            $this->logManager->critical(
                'The order lines differ from the Qliro order',
                [
                    'extra' => $context + [
                        'differences' => $differences,
                        'cart_lines' => $this->describeLines($cartLines),
                        'qliro_lines' => $this->describeLines($qliroLines),
                    ],
                ]
            );
        }

        return $differences;
    }

    /**
     * @param QliroOrderItemInterface[] $lines
     * @return array[]
     */
    private function describeLines(array $lines): array
    {
        $described = [];

        foreach ($lines as $line) {
            $described[] = [
                'merchant_reference' => $line->getMerchantReference(),
                'type' => $line->getType(),
                'quantity' => $line->getQuantity(),
                'price_inc_vat' => $line->getPricePerItemIncVat(),
            ];
        }

        return $described;
    }

    /**
     * Hold the order and say on it which lines differ, the merchant decides what to ship
     *
     * @param Order $order
     * @param array[] $differences
     */
    private function holdForLineDifferences(Order $order, array $differences): void
    {
        if ($order->canHold()) {
            $order->hold();
        }

        // Set even without a hold: the comment is on the order, and no confirmation goes out for it
        $order->getPayment()->setAdditionalInformation(Config::QLIROONE_ADDITIONAL_INFO_LINES_DIFFER, true);

        if ($order->getState() !== Order::STATE_HOLDED) {
            $this->logManager->critical(
                'The order with lines that differ from the Qliro order could not be put on hold',
                ['extra' => ['order_id' => $order->getId(), 'state' => $order->getState()]]
            );
        }

        $lines = [];

        foreach ($differences as $difference) {
            $line = sprintf(
                '%s: %s in the order, %s in Qliro (%s)',
                $difference['merchant_reference'],
                $difference['cart_quantity'] ?? 0,
                $difference['qliro_quantity'] ?? 0,
                $difference['reason']
            );

            if ($difference['reason'] === LineDifferences::REASON_PRICE) {
                $line .= sprintf(
                    ', %s in the order, %s in Qliro including VAT',
                    $difference['cart_price']['inc_vat'] ?? '',
                    $difference['qliro_price']['inc_vat'] ?? ''
                );
            }

            $lines[] = $line;
        }

        try {
            $order->addCommentToStatusHistory(
                __('The order lines differ from what Qliro reserved, check them before shipping: %1', implode('; ', $lines))
            )->setIsCustomerNotified(false);

            $this->orderRepository->save($order);
        } catch (\Throwable $exception) {
            // The order is paid, a hold that cannot be saved does not keep it from its link. A later save of it may still carry the hold
            $this->logManager->critical(
                'Could not save the hold of the order with lines that differ from the Qliro order: ' . $exception->getMessage(),
                ['extra' => ['order_id' => $order->getId(), 'differences' => $differences]]
            );
        }
    }

    /**
     * Act on the order based on the qliro order status
     * It can be one of:
     * - Completed - the order can be shipped
     * - OnHold - review of buyer require more time
     * - Refused - deny the purchase
     *
     * @param Order $order
     * @param LinkInterface|null $link the link already resolved for this Qliro order; when omitted
     *        it is loaded by Magento order id (kept for backward compatibility)
     * @return bool
     */
    public function applyQliroOrderStatus($order, ?LinkInterface $link = null)
    {
        $orderId = $order->getId();

        try {
            /**
             * PLIN-373: prefer the link the caller already resolved for THIS Qliro order (by Qliro
             * order id). Re-loading by Magento order id alone can return a stale/foreign link row
             * when a Magento order id has been reused (a store DB reset/restore leaves an old link
             * carrying the same order id), which pointed order-management calls at another merchant's
             * Qliro order (MERCHANT_MISMATCH / ORDER_NOT_FOUND) and left the placed order with its
             * temporary generated reference.
             */
            if ($link === null) {
                $link = $this->linkRepository->getByOrderId($orderId);
            }

            // Saved with the status below, before the confirmation goes out. A failed save keeps it for a later push
            $storedShipping = $this->applyStoredShippingUpdate($order, $link);

            switch ($link->getQliroOrderStatus()) {
                case CheckoutStatusInterface::STATUS_COMPLETED:
                    // Held for lines that differ, the merchant sends it once they are sorted out
                    $linesDiffer = (bool)$order->getPayment()?->getAdditionalInformation(
                        Config::QLIROONE_ADDITIONAL_INFO_LINES_DIFFER
                    );
                    $canSend = $order->getCanSendNewEmailFlag() || $order->getData(HoldOrderConfirmation::HELD);

                    if ($canSend && !$order->getEmailSent() && !$linesDiffer) {
                        try {
                            $this->orderSender->send($order);
                        } catch (\Exception $exception) {
                            $this->logManager->critical(
                                $exception,
                                [
                                    'extra' => [
                                        'order_id' => $orderId,
                                    ],
                                ]
                            );
                        }
                    }

                    $this->merchantReference->sendOnce($order, $link);

                    // Finally apply state, this also saves the order and payment
                    $this->applyOrderState($order, Order::STATE_NEW);
                    break;

                case CheckoutStatusInterface::STATUS_ONHOLD:
                    $this->applyOrderState($order, Order::STATE_PAYMENT_REVIEW);
                    break;

                case CheckoutStatusInterface::STATUS_REFUSED:
                    $link->setIsActive(false);
                    $link->setMessage(sprintf('Order #%s marked as canceled', $order->getIncrementId()));
                    $this->linkRepository->save($link);

                    $order->addCommentToStatusHistory(
                        'Customer payment was refused by Qliro. Proceeding with order cancellation.'
                    )->setIsCustomerNotified(false);

                    // A held order cannot be canceled
                    if ($order->canUnhold()) {
                        if (!$order->getHoldBeforeState()) {
                            $this->stateStatus->setKeepingHold($order, Order::STATE_PENDING_PAYMENT);
                        }
                        $order->unhold();
                    }

                    $order->getPayment()->setNotificationResult(true);
                    $order->getPayment()->deny(false);

                    $this->orderRepository->save($order);

                    break;

                case CheckoutStatusInterface::STATUS_IN_PROCESS:
                default:
                    $this->logManager->debug(
                        'Order status is not completed, on hold or refused',
                        [
                            'extra' => [
                                'order_id' => $orderId,
                                'qliro_order_id' => $link->getQliroOrderId(),
                                'qliro_order_status' => $link->getQliroOrderStatus(),
                            ],
                        ]
                    );
                    return false;
            }

            if ($storedShipping) {
                $this->discardStoredShippingUpdate($link);
            }

            return true;
        } catch (\Exception $exception) {
            $this->logManager->critical(
                $exception,
                [
                    'extra' => [
                        'order_id' => $orderId,
                    ],
                ]
            );

            return false;
        }
    }

    /**
     * Add information regarding this purchase to Quote, which will transfer to Order
     *
     * @param \Qliro\QliroOne\Api\Data\LinkInterface $link
     * @param \Qliro\QliroOne\Api\Data\QliroOrderPaymentMethodInterface $paymentMethod
     * @param \Qliro\QliroOne\Api\Data\QliroOrderItemInterface[] $reservationItems
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function addAdditionalInfoToQuote($link, $paymentMethod, array $reservationItems = [])
    {
        $payment = $this->getQuote()->getPayment();
        $payment->setAdditionalInformation(Config::QLIROONE_ADDITIONAL_INFO_QLIRO_ORDER_ID, $link->getQliroOrderId());
        $payment->setAdditionalInformation(Config::QLIROONE_ADDITIONAL_INFO_REFERENCE, $link->getReference());
        $payment->setAdditionalInformation(
            Config::QLIROONE_ADDITIONAL_INFO_DISCOUNT_CARRIES_VAT,
            true
        );
        $payment->setAdditionalInformation(
            Config::QLIROONE_ADDITIONAL_INFO_LINE_REFERENCE_CARRIES_ITEM_ID,
            true
        );
        $this->roundingAdjustmentStamp?->record($this->getQuote(), $reservationItems);

        if ($paymentMethod) {
            $payment->setAdditionalInformation(
                Config::QLIROONE_ADDITIONAL_INFO_PAYMENT_METHOD_CODE,
                $paymentMethod->getPaymentTypeCode()
            );

            $payment->setAdditionalInformation(
                Config::QLIROONE_ADDITIONAL_INFO_PAYMENT_METHOD_NAME,
                $paymentMethod->getPaymentMethodName()
            );
        }
    }

    /**
     * Record the discount lines Qliro reserved, a capture repeats them exactly
     *
     * @param QliroOrderInterface $qliroOrder
     */
    private function recordReservedDiscount(QliroOrderInterface $qliroOrder): void
    {
        $reservation = $this->discountLines->reservationFor($qliroOrder->getOrderItems() ?? [], $this->getQuote());

        if ($reservation !== null) {
            $this->getQuote()->getPayment()->setAdditionalInformation(
                Config::QLIROONE_ADDITIONAL_INFO_RESERVED_DISCOUNT,
                $reservation
            );
        }
    }

    /**
     * Record an order placed with another delivery or delivery price than the Qliro order carries
     *
     * @param QliroOrderInterface $qliroOrder
     */
    private function logShippingMismatch(QliroOrderInterface $qliroOrder): void
    {
        $storeId = $this->getQuote()->getStoreId();

        // Their lines are not referenced by a rate code
        if ($this->getQuote()->isVirtual()
            || $this->qliroConfig->isUnifaunEnabled($storeId)
            || $this->qliroConfig->isIngridEnabled($storeId)
        ) {
            return;
        }

        $shippingAddress = $this->getQuote()->getShippingAddress();
        $quoteMethod = (string)$shippingAddress->getShippingMethod();
        $quotePrice = (float)$shippingAddress->getShippingInclTax();
        $references = [];
        $qliroPrice = 0.0;

        foreach ($qliroOrder->getOrderItems() ?? [] as $orderItem) {
            if ($orderItem->getType() === QliroOrderItemInterface::TYPE_SHIPPING) {
                $references[] = (string)$orderItem->getMerchantReference();
                $qliroPrice += (float)$orderItem->getPricePerItemIncVat() * (float)$orderItem->getQuantity();
            }
        }

        $isOtherMethod = $references && !in_array($quoteMethod, $references, true);

        if ($isOtherMethod || \abs(\round($quotePrice, 2) - \round($qliroPrice, 2)) > 0.011) {
            $this->logManager->debug(
                'Placing the order with another delivery than the Qliro order carries',
                [
                    'extra' => [
                        'quote_method' => $quoteMethod,
                        'quote_price' => $quotePrice,
                        'qliro_line_references' => $references,
                        'qliro_price' => $qliroPrice,
                        'qliro_secondary_option' => $this->getSecondaryOption($qliroOrder),
                    ],
                ]
            );
        }
    }

    /**
     * @param QliroOrderInterface $order
     * @return void
     */
    private function addAdditionalShippingInfoToQuote(QliroOrderInterface $order)
    {
        $payment = $this->getQuote()->getPayment();
        $secondaryOption = $this->getSecondaryOption($order);

        // Unset too, a quote placed again keeps what an earlier attempt wrote
        if ($secondaryOption === null) {
            $payment->unsAdditionalInformation(Config::QLIROONE_ADDITIONAL_INFO_SHIPPING_SECONDARY_OPTION);
        } else {
            $payment->setAdditionalInformation(
                Config::QLIROONE_ADDITIONAL_INFO_SHIPPING_SECONDARY_OPTION,
                $secondaryOption
            );
        }

        foreach ($order->getOrderItems() as $orderItem) {
            $metadata = $orderItem->getMetadata();
            $additionalShippingProperties = $metadata['AdditionalShippingProperties'] ?? false;
            if (!$additionalShippingProperties) {
                continue;
            }

            $payment->setAdditionalInformation(
                Config::QLIROONE_ADDITIONAL_INFO_SHIPPING_PROPERTIES,
                $additionalShippingProperties
            );
            return;
        }
    }

    /**
     * The secondary option Qliro holds on its shipping line, for methods that are not Unifaun or Ingrid
     *
     * @param QliroOrderInterface $order
     * @return string|null
     */
    private function getSecondaryOption(QliroOrderInterface $order): ?string
    {
        $storeId = $this->getQuote()->getStoreId();

        if ($this->getQuote()->isVirtual()
            || $this->qliroConfig->isUnifaunEnabled($storeId)
            || $this->qliroConfig->isIngridEnabled($storeId)
        ) {
            return null;
        }

        foreach ($order->getOrderItems() ?: [] as $orderItem) {
            if ($orderItem->getType() !== QliroOrderItemInterface::TYPE_SHIPPING) {
                continue;
            }

            $option = $orderItem->getMetadata()['ShippingMethodSecondaryOptionMerchantReference'] ?? null;

            if (is_scalar($option) && (string)$option !== '') {
                return (string)$option;
            }
        }

        return null;
    }

    /**
     * Apply a proper state with a status registered for it, unless the order is past checkout
     *
     * @param \Magento\Sales\Model\Order $order
     * @param string $state
     */
    private function applyOrderState(Order $order, $state)
    {
        $status = Order::STATE_NEW === $state ? (string)$this->qliroConfig->getOrderStatus() : null;

        $this->stateStatus->setFromCheckout($order, $state, $status);
        $this->orderRepository->save($order);
    }

    /**
     * If recurring is enabled and selected in the quote, sets next recurring order date
     *
     * @return void
     */
    private function prepareQuoteRecurringInfo(): void
    {
        if (!$this->qliroConfig->isUseRecurring()) {
            return;
        }

        $recurringInfo = $this->recurringDataService->quoteGetter($this->getQuote());
        if (!$recurringInfo->getEnabled()) {
            return;
        }

        $this->recurringDataService->scheduleNextRecurringOrder($this->getQuote());
    }

    /**
     * If recurring is enabled and selected for order, will save a Recurring Info entity for the order
     *
     * @param Order $order
     * @param string $personalNumber
     * @return void
     */
    private function handlePlacedOrderRecurringInfo(Order $order, $personalNumber): void
    {
        if (!$this->qliroConfig->isUseRecurring()) {
            return;
        }

        $recurringInfo = $this->recurringDataService->orderGetter($order);
        if (!$recurringInfo->getEnabled()) {
            return;
        }

        $this->recurringDataService->saveNewOrderRecurringInfo($order, $personalNumber);
    }
}
