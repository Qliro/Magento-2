<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Observer;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Manager as EventManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Url;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\Success\Session as SuccessSession;

class QliroCheckoutRedirect implements ObserverInterface
{
    /**
     * @var \Magento\Framework\Event\Manager
     */
    private $manager;

    /**
     * @var \Magento\Framework\Url
     */
    private $url;

    /**
     * @var Session
     */
    private $session;

    /**
     * @var \Qliro\QliroOne\Model\Config
     */
    private $qliroConfig;

    /**
     * @var SuccessSession
     */
    private $successSession;

    private ActionFlag $actionFlag;

    /**
     * Inject dependencies
     *
     * @param \Magento\Framework\Event\Manager $manager
     * @param \Magento\Framework\Url $urlModel
     * @param \Magento\Checkout\Model\Session $session
     * @param \Qliro\QliroOne\Model\Config $qliroConfig
     * @param SuccessSession $successSession
     * @param ActionFlag|null $actionFlag
     */
    public function __construct(
        EventManager $manager,
        Url $urlModel,
        Session $session,
        Config $qliroConfig,
        SuccessSession $successSession,
        ?ActionFlag $actionFlag = null
    ) {
        $this->url = $urlModel;
        $this->manager = $manager;
        $this->session = $session;
        $this->qliroConfig = $qliroConfig;
        $this->successSession = $successSession;
        // Optional so a store constructing this class with the old signature keeps working
        $this->actionFlag = $actionFlag ?? ObjectManager::getInstance()->get(ActionFlag::class);
    }

    /**
     * Override the redirect to checkout but make it possible to control this override in custom extensions
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        $this->successSession->clear();

        $state = new DataObject();

        $state->setData([
            'redirect_url' => $this->url->getRouteUrl('checkout/qliro'),
        ]);

        if ($this->qliroConfig->getShowAsPaymentMethod()) {
            $state->setMustDisable(true);
        }

        $this->manager->dispatch(
            'qliroone_override_load_checkout',
            [
                'state' => $state,
                'checkout_observer' => $observer,
            ]
        );

        $mustEnable = $state->getMustEnable();
        $mustDisable = $state->getMustDisable();
        $qliroOverride = $this->session->getQliroOverride();


        if ($mustEnable || (!$mustDisable&& !$qliroOverride && $this->qliroConfig->isActive())) {
            // Without the flag Magento renders its own checkout behind the redirect
            $this->actionFlag->set('', ActionInterface::FLAG_NO_DISPATCH, '1');
            $observer->getControllerAction()->getResponse()->setRedirect($state->getRedirectUrl());
        }
    }
}
