<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\QliroOrder\Builder;

use Magento\Framework\App\Area;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validator\Exception;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\SubmitQuoteValidator;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use Qliro\QliroOne\Api\Data\QliroOrderItemInterface;
use Qliro\QliroOne\Api\Data\ValidateOrderNotificationInterface;
use Qliro\QliroOne\Api\Data\ValidateOrderResponseInterface;
use Qliro\QliroOne\Api\Data\ValidateOrderResponseInterfaceFactory;
use Qliro\QliroOne\Api\StockAvailabilityInterface;
use Qliro\QliroOne\Model\QliroOrder\LineDifferences;
use Qliro\QliroOne\Model\Quote\WholeQuantityValidator;
use Qliro\QliroOne\Model\Stock\QuoteLines;
use Qliro\QliroOne\Model\Logger\Manager as LogManager;
use Magento\Quote\Model\CustomerManagement;
use \Qliro\QliroOne\Model\Config;

/**
 * Shipping Methods Builder class
 */
class ValidateOrderBuilder
{
    /**
     * @var ValidateOrderNotificationInterface
     */
    private $validationRequest;

    /**
     * @var \Magento\Quote\Model\Quote
     */
    private $quote;

    /**
     * Whether the validate callback moved the quote to Qliro's method
     */
    private bool $methodSwitched = false;

    /**
     * Inject dependencies
     *
     * @param ValidateOrderResponseInterfaceFactory $validateOrderResponseFactory
     * @param StockAvailabilityInterface $stockAvailability
     * @param QuoteLines $quoteLines
     * @param OrderItemsBuilder $orderItemsBuilder
     * @param LogManager $logManager
     * @param SubmitQuoteValidator $submitQuoteValidator
     * @param CustomerManagement $customerManagement
     * @param Config $config
     * @param WholeQuantityValidator $wholeQuantityValidator
     * @param CartRepositoryInterface|null $quoteRepository
     * @param StoreManagerInterface|null $storeManager
     * @param Emulation|null $storeEmulation
     * @param LineDifferences|null $lineDifferences
     * @param EventManager|null $eventManager
     */
    public function __construct(
        private ValidateOrderResponseInterfaceFactory $validateOrderResponseFactory,
        private StockAvailabilityInterface $stockAvailability,
        private QuoteLines $quoteLines,
        private OrderItemsBuilder $orderItemsBuilder,
        private LogManager $logManager,
        private SubmitQuoteValidator $submitQuoteValidator,
        private CustomerManagement $customerManagement,
        private Config $config,
        private WholeQuantityValidator $wholeQuantityValidator,
        private ?CartRepositoryInterface $quoteRepository = null,
        private ?StoreManagerInterface $storeManager = null,
        private ?Emulation $storeEmulation = null,
        private ?LineDifferences $lineDifferences = null,
        private ?EventManager $eventManager = null
    ) {
    }


    /**
     * Set quote for data extraction
     *
     * @param \Magento\Quote\Api\Data\CartInterface $quote
     * @return $this
     */
    public function setQuote(CartInterface $quote)
    {
        $this->quote = $quote;

        return $this;
    }

    /**
     * Set validation request for data extraction
     *
     * @param ValidateOrderNotificationInterface $validationRequest
     * @return $this
     */
    public function setValidationRequest($validationRequest)
    {
        $this->validationRequest = $validationRequest;

        return $this;
    }

    /**
     * @return \Qliro\QliroOne\Api\Data\ValidateOrderResponseInterface
     */
    public function create()
    {
        if (empty($this->quote)) {
            throw new \LogicException('Quote entity is not set.');
        }

        if (empty($this->validationRequest)) {
            throw new \LogicException('QliroOne validation request is not set.');
        }

        /** @var \Qliro\QliroOne\Api\Data\ValidateOrderResponseInterface $container */
        $container = $this->validateOrderResponseFactory->create();
        $this->methodSwitched = false;

        $allInStock = $this->checkItemsInStock();

        if (!$allInStock) {
            $this->logManager->debug('Not all products are in stock: ' . $this->quote->getId());
            $this->quote = null;
            $this->validationRequest = null;

            return $container->setDeclineReason(ValidateOrderResponseInterface::REASON_OUT_OF_STOCK);
        }

        $fractionalLines = $this->wholeQuantityValidator->fractionalLines($this->quote);

        if ($fractionalLines) {
            $this->quote = null;
            $this->validationRequest = null;
            $this->logValidateError(
                'create',
                'a line Qliro cannot carry the quantity of',
                $fractionalLines
            );

            return $container->setDeclineReason(ValidateOrderResponseInterface::REASON_OTHER);
        }

        if (!$this->isQliroShippingDataValid()) {
            $this->quote = null;
            $this->validationRequest = null;
            $this->logValidateError(
                'create',
                'No shipping method selected in qliro'
            );

            return $container->setDeclineReason(ValidateOrderResponseInterface::REASON_SHIPPING);
        }

        $shippingDecline = $this->applySelectedShippingMethod();

        if ($shippingDecline === null
            && !$this->quote->isVirtual()
            && !$this->quote->getShippingAddress()->getShippingMethod()
        ) {
            $shippingDecline = ValidateOrderResponseInterface::REASON_SHIPPING;
            $this->logValidateError('create', 'not a virtual order, invalid shipping method selected');
        }

        if ($shippingDecline !== null) {
            $this->quote = null;
            $this->validationRequest = null;

            return $container->setDeclineReason($shippingDecline);
        }

        try {
            $this->logManager->debug('Starting to validate address for quote id: ' . $this->quote->getId());
            $this->customerManagement->validateAddresses($this->quote);
        } catch (Exception $e) {
            $this->logManager->debug('Validation address failed for quote id: ' . $this->quote->getId());
            $this->quote = null;
            $this->validationRequest = null;
            $this->logValidateError(
                'create',
                $e->getMessage(),
                ['trace' => $e->getTraceAsString()]
            );

            return $container->setDeclineReason(ValidateOrderResponseInterface::REASON_POSTAL_CODE);
        }

        $orderItemsFromQuote = $this->orderItemsBuilder->setQuote($this->quote)->create();

        $this->logManager->debug('Starting to compare quote and Qliro order items: ' . $this->quote->getId());
        $allMatch = $this->compareQuoteAndQliroOrderItems(
            $orderItemsFromQuote,
            $this->validationRequest->getOrderItems()
        );

        if (!$allMatch) {
            $this->logManager->debug('Not all order lines match: ' . $this->quote->getId());
            $this->quote = null;
            $this->validationRequest = null;
            return $container->setDeclineReason(ValidateOrderResponseInterface::REASON_OTHER);
        }

        try {
            $this->logManager->debug('Starting to validate quote: ' . $this->quote->getId());
            $this->submitQuoteValidator->validateQuote($this->quote);
            $this->logManager->debug('Finished to validate quote: ' . $this->quote->getId());
        } catch (Exception|LocalizedException $e) {
            $this->logManager->debug('Validation failed for quote: ' . $this->quote->getId());
            $this->quote = null;
            $this->validationRequest = null;
            $this->logValidateError(
                'create',
                $e->getMessage(),
                ['trace' => $e->getTraceAsString()]
            );

            return $container->setDeclineReason(ValidateOrderResponseInterface::REASON_OTHER);
        }

        $this->dispatchConfirmedShipping();
        $container->setDeclineReason(null);

        $this->quote = null;
        $this->validationRequest = null;

        return $container;
    }

    /**
     * Validates if the Qliro shipping data is valid based on shipping method, order items, and configuration.
     *
     * @return bool Returns true if the shipping data is valid; otherwise, false.
     */
    private function isQliroShippingDataValid() :bool
    {
        if ($this->quote->isVirtual()) {
            return true;
        }

        $isIngridEnabled = $this->config->isIngridEnabled($this->quote->getStoreId());
        if (!$isIngridEnabled && !$this->validationRequest->getSelectedShippingMethod()) {
            return false;
        }

        $isShippingMethodFound = false;
        foreach ($this->validationRequest->getOrderItems() as $item) {
            if ($item->getType() !== \Qliro\QliroOne\Api\Data\QliroOrderItemInterface::TYPE_SHIPPING) {
                continue;
            }

            $isShippingMethodFound = true;
        }

        if ($isIngridEnabled && !$isShippingMethodFound) {
            return false;
        }

        return true;
    }

    /**
     * Put the quote on the delivery Qliro validates, which is the one the buyer paid for
     *
     * A late browser update can leave the quote on another method (PLIN-461), and rating again
     * under an address that arrived later can leave it on none (PLIN-376).
     *
     * @return string|null The decline reason, null when the quote may be placed
     */
    private function applySelectedShippingMethod(): ?string
    {
        // A quote that is already an order is left alone, as the stock check does for a resent callback
        if ($this->quote->isVirtual() || !$this->quote->getIsActive()) {
            return null;
        }

        $storeId = $this->quote->getStoreId();

        // Both put one fixed code of their own on the quote, which Qliro's selection is not
        if ($this->config->isUnifaunEnabled($storeId) || $this->config->isIngridEnabled($storeId)) {
            return null;
        }

        $code = (string)$this->validationRequest->getSelectedShippingMethod();
        $shippingAddress = $this->quote->getShippingAddress();
        $quoteMethod = (string)$shippingAddress->getShippingMethod();
        // A quote on a method of its own is accepted on it as before, one on none has nothing to place
        $unplaceable = $quoteMethod === '' ? ValidateOrderResponseInterface::REASON_SHIPPING : null;

        if ($code === '' || $code === $quoteMethod) {
            return $code === '' ? $unplaceable : null;
        }

        // The callback runs in the default store view, and totals are collected in the current one's currency
        try {
            $isEmulated = $this->emulateQuoteStore();
        } catch (\Throwable $exception) {
            $this->logValidateError(
                'applySelectedShippingMethod',
                'could not enter the quote store view: ' . $exception->getMessage(),
                ['quote_method' => $quoteMethod, 'qliro_method' => $code]
            );

            return $unplaceable;
        }

        try {
            $ratesAreFresh = false;

            if (!$shippingAddress->getShippingRateByCode($code)) {
                // The saved rates can predate the address the carriers answer for now (PLIN-376)
                $shippingAddress->setCollectShippingRates(true);
                $shippingAddress->collectShippingRates();
                $ratesAreFresh = true;
            }

            if (!$shippingAddress->getShippingRateByCode($code)) {
                $offered = [];

                foreach ($shippingAddress->getAllShippingRates() as $rate) {
                    $offered[] = $rate->getCode();
                }

                // What the carriers answered and which parts of the address they had, not its values
                $this->logValidateError(
                    'applySelectedShippingMethod',
                    'the method Qliro selected is not among the rates',
                    [
                        'quote_method' => $quoteMethod,
                        'qliro_method' => $code,
                        'offered_methods' => $offered,
                        'address_has' => [
                            'street' => (bool)$shippingAddress->getStreetLine(1),
                            'city' => (bool)$shippingAddress->getCity(),
                            'postcode' => (bool)$shippingAddress->getPostcode(),
                            'country' => (bool)$shippingAddress->getCountryId(),
                        ],
                    ]
                );

                return $unplaceable;
            }

            return $this->switchToSelectedMethod($code, $quoteMethod, $ratesAreFresh);
        } catch (\Exception $exception) {
            $this->logValidateError(
                'applySelectedShippingMethod',
                'could not apply the method Qliro selected: ' . $exception->getMessage(),
                ['quote_method' => $quoteMethod, 'qliro_method' => $code]
            );

            return $unplaceable;
        } finally {
            if ($isEmulated) {
                $this->getStoreEmulation()->stopEnvironmentEmulation();
            }
        }
    }

    /**
     * Move the quote to the method Qliro selected, at Qliro's price, and save it
     *
     * @param string $code
     * @param string $quoteMethod
     * @param bool $ratesAreFresh Whether the rates were just collected for the current address
     * @return string|null The decline reason, null when the quote is on the method
     */
    private function switchToSelectedMethod(string $code, string $quoteMethod, bool $ratesAreFresh): ?string
    {
        $shippingAddress = $this->quote->getShippingAddress();
        $this->putQuoteOnMethod($code);

        // Saved rates price only the address they were rated for, the carriers are asked again otherwise
        $collectRates = $shippingAddress->getCollectShippingRates();
        $reRate = !$ratesAreFresh && $this->hasRatedAddressChanged();
        $shippingAddress->setCollectShippingRates($reRate);
        $this->quote->setTotalsCollectedFlag(false);
        $this->quote->collectTotals();

        // A cart rule can grant free shipping only once the totals are collected, saved rates predate it
        if (!$reRate && $shippingAddress->dataHasChangedFor('free_shipping')) {
            $shippingAddress->setCollectShippingRates(true);
            $this->quote->setTotalsCollectedFlag(false);
            $this->quote->collectTotals();
        }

        $shippingAddress->setCollectShippingRates($collectRates);

        // Rated again for the new address, core clears a method the carriers no longer offer.
        // Not getShippingRateByCode(), which still finds the rates the rating marked deleted
        if ((string)$shippingAddress->getShippingMethod() !== $code) {
            $this->logValidateError(
                'applySelectedShippingMethod',
                'the method Qliro selected is not among the rates for the changed address',
                ['qliro_method' => $code]
            );
            $this->putQuoteOnMethod($quoteMethod === '' ? null : $quoteMethod);

            return ValidateOrderResponseInterface::REASON_SHIPPING;
        }

        $quotePrice = (float)$shippingAddress->getShippingInclTax();
        $qliroPrice = $this->getQliroShippingPrice();

        // One öre of slack, the two amounts are rounded by different code
        if (\abs(\round($quotePrice, 2) - \round($qliroPrice, 2)) > 0.011) {
            $this->logValidateError(
                'applySelectedShippingMethod',
                'the store prices the method Qliro selected differently',
                ['qliro_method' => $code, 'quote_price' => $quotePrice, 'qliro_price' => $qliroPrice]
            );
            // Nothing is saved on a decline, and the quote in memory is not left on the refused method
            $this->putQuoteOnMethod($quoteMethod === '' ? null : $quoteMethod);

            // A price disagreement, like one on a product line, not a delivery the address cannot get
            return ValidateOrderResponseInterface::REASON_OTHER;
        }

        // Saved, so placing the order starts from it even when the Qliro order has no shipping line.
        // A failed save is no reason to refuse the payment, placing applies the Qliro line again
        try {
            $this->getQuoteRepository()->save($this->quote);
        } catch (\Exception $exception) {
            $this->logValidateError(
                'applySelectedShippingMethod',
                'could not save the quote on the method Qliro selected: ' . $exception->getMessage(),
                ['qliro_method' => $code]
            );
        }

        $this->methodSwitched = true;
        $this->logManager->debug(
            'CALLBACK:VALIDATE: applied the method Qliro selected',
            ['extra' => ['quote_id' => $this->quote->getId(), 'quote_method' => $quoteMethod, 'qliro_method' => $code]]
        );

        return null;
    }

    /**
     * Enter the quote's store view unless it is the current one
     *
     * @return bool Whether an emulation was started, only a start that took owns a stop
     */
    private function emulateQuoteStore(): bool
    {
        $quoteStoreId = (int)$this->quote->getStoreId();

        if ($quoteStoreId <= 0 || $quoteStoreId === (int)$this->getStoreManager()->getStore()->getId()) {
            return false;
        }

        $this->getStoreEmulation()->startEnvironmentEmulation($quoteStoreId, Area::AREA_FRONTEND, true);

        // Magento refuses a nested emulation silently
        return $quoteStoreId === (int)$this->getStoreManager()->getStore()->getId();
    }

    /**
     * The grand total and shipping of the quote, in minor units
     *
     * @return int[]
     */
    private function confirmedTotals(): array
    {
        return [
            (int)round((float)$this->quote->getGrandTotal() * 100),
            (int)round((float)$this->quote->getShippingAddress()->getShippingInclTax() * 100),
        ];
    }

    /**
     * Pass the method and secondary option Qliro confirms to merchant code, the browser update can be late or lost
     *
     * Runs on an accepted order only. The quote is saved when an observer sets can_save_quote.
     */
    private function dispatchConfirmedShipping(): void
    {
        if ($this->quote->isVirtual() || !$this->quote->getIsActive()) {
            return;
        }

        $storeId = $this->quote->getStoreId();

        if ($this->config->isUnifaunEnabled($storeId) || $this->config->isIngridEnabled($storeId)) {
            return;
        }

        $code = (string)$this->validationRequest->getSelectedShippingMethod();

        // Only a quote on Qliro's method, a code without a rate leaves it on its own
        if ($code === '' || $code !== (string)$this->quote->getShippingAddress()->getShippingMethod()) {
            return;
        }

        $option = (string)$this->validationRequest->getSelectedShippingSecondaryOption();
        $context = ['quote_id' => $this->quote->getId(), 'qliro_method' => $code, 'qliro_option' => $option];

        // @codingStandardsIgnoreStart
        // phpcs:disable
        $container = new DataObject(
            [
                'shipping_method' => $code,
                'secondary_option' => $option === '' ? null : $option,
                'shipping_price' => $this->getQliroShippingPrice(),
                // As in the browser update, true when the method changed
                'can_save_quote' => $this->methodSwitched,
                // The validate callback may still write the quote
                'qliro_order_validated' => false,
                'qliro_validate_callback' => true,
            ]
        );
        // @codingStandardsIgnoreEnd
        // phpcs:enable

        $isEmulated = false;
        // What Qliro confirmed, an observer that moves it must not have the quote saved under it
        $confirmed = $this->confirmedTotals();

        // A failing observer or save is no reason to refuse the payment
        try {
            // Observers read store scoped config, as in the browser update
            $isEmulated = $this->emulateQuoteStore();
            $this->getEventManager()->dispatch(
                'qliroone_shipping_method_update_before',
                ['quote' => $this->quote, 'container' => $container]
            );

            if ($container->getCanSaveQuote() && $this->confirmedTotals() !== $confirmed) {
                $container->setCanSaveQuote(false);
                $this->logValidateError(
                    'dispatchConfirmedShipping',
                    'an observer changed the totals Qliro confirmed, the quote is not saved',
                    $context + ['confirmed' => $confirmed, 'after' => $this->confirmedTotals()]
                );
            }

            if ($container->getCanSaveQuote()) {
                // Options left by the save in applySelectedShippingMethod() would make Magento
                // rebuild a bundle at catalog prices
                foreach ($this->quote->getAllItems() as $item) {
                    $item->unsetData('product_option');
                }
                $this->getQuoteRepository()->save($this->quote);
            }
        } catch (\Throwable $exception) {
            $this->logValidateError(
                'dispatchConfirmedShipping',
                'could not pass on the confirmed shipping: ' . $exception->getMessage(),
                $context
            );

            return;
        } finally {
            if ($isEmulated) {
                $this->getStoreEmulation()->stopEnvironmentEmulation();
            }
        }

        $this->logManager->debug(
            'CALLBACK:VALIDATE: passed on the confirmed shipping',
            ['extra' => $context + ['quote_saved' => (bool)$container->getCanSaveQuote()]]
        );
    }

    /**
     * Whether the address differs from the one loaded with the quote, which the saved rates were rated for
     *
     * The validate callback writes Qliro's address on the quote before this builder runs.
     *
     * @return bool
     */
    private function hasRatedAddressChanged(): bool
    {
        $shippingAddress = $this->quote->getShippingAddress();

        foreach (['country_id', 'region_id', 'region', 'postcode', 'city', 'street'] as $field) {
            if ($shippingAddress->dataHasChangedFor($field)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Put the address and the shipping assignment on a method, the repository saves the assignment's
     *
     * @param string|null $code
     */
    private function putQuoteOnMethod(?string $code): void
    {
        $this->quote->getShippingAddress()->setShippingMethod($code);

        $assignments = $this->quote->getExtensionAttributes()
            ? $this->quote->getExtensionAttributes()->getShippingAssignments()
            : null;

        foreach (is_array($assignments) ? $assignments : [] as $assignment) {
            $assignment->getShipping()->setMethod($code);
        }
    }

    /**
     * What Qliro charges for delivery on this order, VAT included
     *
     * @return float Zero when the order carries no shipping line, which is what Qliro charges then
     */
    private function getQliroShippingPrice(): float
    {
        $total = 0.0;

        foreach ($this->validationRequest->getOrderItems() ?? [] as $item) {
            if ($item->getType() === QliroOrderItemInterface::TYPE_SHIPPING) {
                $total += (float)$item->getPricePerItemIncVat() * (float)$item->getQuantity();
            }
        }

        return $total;
    }

    /**
     * These are resolved on first use, Magento passes null for an optional argument instead of injecting it
     *
     * @return CartRepositoryInterface
     */
    private function getQuoteRepository(): CartRepositoryInterface
    {
        return $this->quoteRepository
            ??= ObjectManager::getInstance()->get(CartRepositoryInterface::class);
    }

    private function getStoreManager(): StoreManagerInterface
    {
        return $this->storeManager ??= ObjectManager::getInstance()->get(StoreManagerInterface::class);
    }

    private function getStoreEmulation(): Emulation
    {
        return $this->storeEmulation ??= ObjectManager::getInstance()->get(Emulation::class);
    }

    private function getEventManager(): EventManager
    {
        return $this->eventManager ??= ObjectManager::getInstance()->get(EventManager::class);
    }

    private function getLineDifferences(): LineDifferences
    {
        return $this->lineDifferences ??= ObjectManager::getInstance()->get(LineDifferences::class);
    }

    /**
     * Check whether every line can be sold in the quantity the cart asks for
     *
     * @return bool
     */
    private function checkItemsInStock()
    {
        /*
         * A cart that has already become an order has taken its own stock, and an inventory that
         * counts reservations counts that against it. A validate callback sent again after the
         * order was placed would be refused on the stock the order itself is holding.
         */
        if (!$this->quote->getIsActive()) {
            return true;
        }

        $lines = $this->quoteLines->fromQuote($this->quote);
        $websiteId = (int)$this->quote->getStore()->getWebsiteId();

        foreach ($this->stockAvailability->areSalable($lines, $websiteId) as $sku => $isSalable) {
            if ($isSalable) {
                continue;
            }

            $this->logValidateError(
                'checkItemsInStock',
                'not enough stock',
                ['sku' => $sku, 'qty' => $lines[$sku]['qty'] ?? null]
            );

            return false;
        }

        return true;
    }

    /**
     * Return true if the quote items and QliroOne order items match
     *
     * @param QliroOrderItemInterface[] $quoteItems
     * @param QliroOrderItemInterface[] $qliroOrderItems
     * @return bool
     */
    private function compareQuoteAndQliroOrderItems($quoteItems, $qliroOrderItems)
    {
        if (!$quoteItems) {
            $this->logValidateError('compareQuoteAndQliroOrderItems','no Cart Items');
            return false;
        }

        if (!$qliroOrderItems) {
            $this->logValidateError('compareQuoteAndQliroOrderItems','no Qliro Items');
            return false;
        }

        $differences = $this->getLineDifferences()->between($quoteItems, $qliroOrderItems);

        if ($differences) {
            $this->logValidateError('compareQuoteAndQliroOrderItems', 'lines differ', ['lines' => $differences]);
            return false;
        }

        return true;
    }

    /**
     * @param string $function
     * @param string $reason
     * @param array $details
     */
    private function logValidateError($function, $reason, $details = [])
    {
        $this->logManager->debug(
            'CALLBACK:VALIDATE',
            [
                'extra' => [
                    'function' => $function,
                    'reason' => $reason,
                    'details' => $details,
                ],
            ]
        );
    }
}
