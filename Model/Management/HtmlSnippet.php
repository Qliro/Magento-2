<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Management;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Qliro\QliroOne\Model\Exception\AlreadyPlacedException;
use Qliro\QliroOne\Model\Exception\NoOrderLinesException;
use Qliro\QliroOne\Model\Exception\UnsupportedQuoteException;
use Qliro\QliroOne\Model\Logger\Manager;
use Qliro\QliroOne\Model\Quote\GuestEmail;
use Magento\Framework\App\Response\Http;
use \Qliro\QliroOne\Api\LinkRepositoryInterface;
/**
 * QliroOne management class
 */
class HtmlSnippet extends AbstractManagement
{
    private readonly MessageManager $messageManager;

    /**
     * Inject dependencies
     *
     * @param QliroOrder $qliroOrder
     * @param Manager $logManager
     * @param Http $http
     * @param LinkRepositoryInterface $linkRepository
     * @param Escaper $escaper
     * @param MessageManager|null $messageManager
     */
    public function __construct(
        private readonly QliroOrder $qliroOrder,
        private readonly  Manager $logManager,
        private readonly  Http $http,
        private readonly  LinkRepositoryInterface $linkRepository,
        private readonly Escaper $escaper,
        ?MessageManager $messageManager = null
    ) {
        $this->messageManager = $messageManager ?? ObjectManager::getInstance()->get(MessageManager::class);
    }

    /**
     * Fetch an HTML snippet from QliroOne order, leaving the caller to answer for a failure
     *
     * The checkout page turns a failure into page content, an ajax caller into a payload, so the
     * fetch itself lives here and each caller keeps its own answer.
     *
     * @return string
     * @throws AlreadyPlacedException
     * @throws NoOrderLinesException when the cart has no line Qliro can take
     */
    public function fetch(): string
    {
        try {
            $link = $this->linkRepository->getByQuoteId((int)$this->getQuote()->getId());

            // A payment under way keeps the order it pays, whatever email the guest typed since
            if ($link->getIsLocked() || $link->getValidatedAt() !== null) {
                $this->getQuote()->unsetData(GuestEmail::QUOTE_KEY);
            }

            $this->linkRepository->unlock((int)$this->getQuote()->getId());
        } catch (NoSuchEntityException $exception) {
            // No link for this quote yet, so there is nothing to unlock
        }

        return (string)$this->qliroOrder->setQuote($this->getQuote())->get()->getOrderHtmlSnippet();
    }

    /**
     * Fetch an HTML snippet from QliroOne order
     *
     * @return string
     */
    public function get(): string
    {
        try {
            return $this->fetch();
        } catch (AlreadyPlacedException $exception) {
            $this->logManager->debug('The order has already been placed. Redirecting to pending order page.');
            $this->http->setRedirect(
                $this->getQuote()->getStore()->getUrl('checkout/qliro/pending')
            );
            return '';
        } catch (NoOrderLinesException $exception) {
            $this->messageManager->addNoticeMessage($exception->getMessage());
            $this->http->setRedirect($this->getQuote()->getStore()->getUrl('checkout/cart'));

            return '';
        } catch (UnsupportedQuoteException $exception) {
            /*
             * The cart, not the checkout, is what the buyer has to change, and the reload link
             * below would only bring them back here. The message says what to do, so it is shown in
             * place of the widget.
             */
            $this->logManager->debug('The cart cannot be paid for with Qliro: ' . $exception->getMessage());

            return (string)$this->escaper->escapeHtml($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logManager->critical(
                sprintf(
                    'QliroOne Checkout has failed to load. %s',
                    $exception->getMessage()
                ),
                ['exception' => $exception, 'extra' => $exception->getTrace()]
            );

            $openTag = '<a href="javascript:;" onclick="location.reload(true)">';
            $closeTag = '</a>';

            return (string)__(
                'QliroOne Checkout has failed to load. Please try to %1reload page%2.',
                $openTag,
                $closeTag
            );
        }
    }
}
