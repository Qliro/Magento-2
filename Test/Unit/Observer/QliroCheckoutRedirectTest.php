<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Observer;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Response\Http;
use Magento\Framework\Event\Manager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Url;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Model\Config;
use Qliro\QliroOne\Model\Success\Session as SuccessSession;
use Qliro\QliroOne\Observer\QliroCheckoutRedirect;

/**
 * @see \Qliro\QliroOne\Observer\QliroCheckoutRedirect
 */
class QliroCheckoutRedirectTest extends TestCase
{
    /**
     * @dataProvider stores
     */
    public function testMagentosCheckoutRunsOnlyWithoutTheRedirect(bool $isActive): void
    {
        $url = $this->createMock(Url::class);
        $url->method('getRouteUrl')->willReturn('https://store.test/checkout/qliro');
        $config = $this->createMock(Config::class);
        $config->method('isActive')->willReturn($isActive);

        $response = $this->createMock(Http::class);
        $response->expects($isActive ? self::once() : self::never())->method('setRedirect')
            ->with('https://store.test/checkout/qliro');
        $response->expects(self::never())->method('sendResponse');
        $flag = $this->createMock(ActionFlag::class);
        $flag->expects($isActive ? self::once() : self::never())->method('set')
            ->with('', ActionInterface::FLAG_NO_DISPATCH, '1');

        $action = $this->createMock(Action::class);
        $action->method('getResponse')->willReturn($response);

        (new QliroCheckoutRedirect(
            $this->createMock(Manager::class),
            $url,
            $this->createMock(Session::class),
            $config,
            $this->createMock(SuccessSession::class),
            $flag
        ))->execute(new Observer(['controller_action' => $action]));
    }

    public static function stores(): array
    {
        return ['Qliro is on' => [true], 'Qliro is off' => [false]];
    }
}
