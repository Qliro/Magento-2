<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\Quote;

use Magento\Checkout\Model\Session;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Api\Data\LinkInterface;
use Qliro\QliroOne\Api\LinkRepositoryInterface;
use Qliro\QliroOne\Model\Logger\Manager;
use Qliro\QliroOne\Model\Quote\Agent;

/**
 * The cookie opens only the order the store wrote into it
 *
 * @see \Qliro\QliroOne\Model\Quote\Agent
 */
class AgentTest extends TestCase
{
    private const REFERENCE = '000000123';

    private ?string $cookie = null;

    public function testTheBuyerGetsTheirQuoteBack(): void
    {
        $this->agent()->store($this->createMock(Quote::class));

        self::assertNotNull($this->cookie);
        self::assertNotNull($this->agent()->fetchRelevantQuote());
    }

    /**
     * @dataProvider foreignCookies
     */
    public function testACookieTheStoreDidNotWriteOpensNothing(?string $cookie): void
    {
        $this->cookie = $cookie;

        self::assertNull($this->agent()->fetchRelevantQuote());
    }

    public static function foreignCookies(): array
    {
        return [
            'none' => [null],
            'a bare reference' => [self::REFERENCE],
            'a made up signature' => [self::REFERENCE . '.abc'],
            'an empty signature' => [self::REFERENCE . '.'],
            'the signature of another reference' => [self::REFERENCE . '.' . hash('sha256', 'QOMR|000000124')],
        ];
    }

    private function agent(): Agent
    {
        $session = $this->createMock(Session::class);
        $emptyQuote = $this->createMock(Quote::class);
        $emptyQuote->method('getAllVisibleItems')->willReturn([]);
        $session->method('getQuote')->willReturn($emptyQuote);

        $cookies = $this->createMock(CookieManagerInterface::class);
        $cookies->method('getCookie')->willReturnCallback(fn () => $this->cookie);
        $cookies->method('setPublicCookie')->willReturnCallback(function ($name, $value): void {
            $this->cookie = $value;
        });
        $metadata = $this->createMock(CookieMetadataFactory::class);
        $metadata->method('createPublicCookieMetadata')->willReturn($this->createMock(PublicCookieMetadata::class));

        $link = $this->createMock(LinkInterface::class);
        $link->method('getReference')->willReturn(self::REFERENCE);
        $link->method('getQuoteId')->willReturn(17);
        $links = $this->createMock(LinkRepositoryInterface::class);
        $links->method('getByQuoteId')->willReturn($link);
        $links->method('getByReference')->willReturn($link);

        $quotes = $this->createMock(CartRepositoryInterface::class);
        $quotes->method('get')->willReturn($this->createMock(Quote::class));

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(fn ($data) => hash('sha256', (string)$data));

        return new Agent($session, $cookies, $metadata, $links, $quotes, $this->createMock(Manager::class), $encryptor);
    }
}
