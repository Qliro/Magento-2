<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Model\Quote;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Quote\Model\Quote;

/**
 * Put the email a guest typed in the native checkout on the quote a new Qliro order is built from.
 *
 * Core stores it only with set-payment-information, sent alongside the snippet fetch,
 * and never again when the guest goes back and corrects it, so the one the browser sends wins.
 * Kept on the quote object only, under a key no table has a column for: touching an address would
 * have the snippet's quote save write its stale copy over the one set-payment-information saved.
 */
class GuestEmail
{
    public const QUOTE_KEY = 'qliro_guest_email';

    /**
     * @param EmailAddress $emailValidator the one core validates a quote address email with
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly EmailAddress $emailValidator,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * @param Quote $quote
     * @return string|null the email apply() kept on the quote
     */
    public static function read(Quote $quote): ?string
    {
        $email = $quote->getData(self::QUOTE_KEY);

        return is_string($email) && $email !== '' ? $email : null;
    }

    /**
     * @param string|null $email
     * @return string|null what the link keeps of an email: keyed, so a list of addresses cannot be
     *                     matched against it
     */
    public function hash(?string $email): ?string
    {
        $email = trim((string)$email);

        return $email === '' ? null : $this->encryptor->hash(mb_strtolower($email));
    }

    /**
     * @param Quote $quote
     * @param string $email
     * @return bool whether the email was applied
     */
    public function apply(Quote $quote, string $email): bool
    {
        $email = trim($email);

        if ($email === '' || $quote->getCustomerId() || !$this->emailValidator->isValid($email)) {
            return false;
        }

        $quote->setData(self::QUOTE_KEY, $email);

        return true;
    }
}
