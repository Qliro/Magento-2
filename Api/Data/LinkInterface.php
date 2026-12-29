<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Api\Data;

/**
 * Quote/Order/QliroOne Order link interface
 *
 * @api
 */
interface LinkInterface
{
    const FIELD_ID = 'link_id';
    const FIELD_IS_ACTIVE = 'is_active';
    const FIELD_REFERENCE = 'reference';
    const FIELD_QUOTE_ID = 'quote_id';
    const FIELD_QLIRO_ORDER_ID = 'qliro_order_id';
    const FIELD_QLIRO_ORDER_STATUS = 'qliro_order_status';
    const FIELD_ORDER_ID = 'order_id';
    const FIELD_QUOTE_SNAPSHOT = 'quote_snapshot';
    const FIELD_REMOTE_IP = 'remote_ip';
    const FIELD_CREATED_AT = 'created_at';
    const FIELD_UPDATED_AT = 'updated_at';
    const FIELD_MESSAGE= 'message';
    const FIELD_PLACED_AT = 'placed_at';
    const FIELD_UNIFAUN_SHIPPING_AMOUNT = 'unifaun_shipping_amount';
    const FIELD_INGRID_SHIPPING_AMOUNT = 'ingrid_shipping_amount';
    const FIELD_IS_LOCKED = 'is_locked';
    const FIELD_LOCKED_AT = 'locked_at';
    const FIELD_VALIDATED_AT = 'validated_at';
    const FIELD_GUEST_EMAIL_HASH = 'guest_email_hash';

    /**
     * Get ID
     *
     * @return int
     */
    public function getId();

    /**
     * Get "is_active" flag
     *
     * @return int
     */
    public function getIsActive();

    /**
     * Get unique reference hash
     *
     * @return int
     */
    public function getReference();

    /**
     * Get Magento quote ID
     *
     * @return int|null
     */
    public function getQuoteId();

    /**
     * Get Magento order ID
     *
     * @return int|null
     */
    public function getOrderId();

    /**
     * Get QliroOne order ID
     *
     * @return string|null
     */
    public function getQliroOrderId();

    /**
     * Get QliroOne order status
     *
     * @return string|null
     */
    public function getQliroOrderStatus();

    /**
     * Get client ip when link was created
     *
     * @return string
     */
    public function getRemoteIp();

    /**
     * Get creation timestamp
     *
     * @return string
     */
    public function getCreatedAt();

    /**
     * Get timestamp of last update
     *
     * @return string
     */
    public function getUpdatedAt();

    /**
     * Get timestamp of when we start pending view, basically when qliro has placed the order
     *
     * @return string
     */
    public function getPlacedAt();

    /**
     * Get hash reflecting qliro order
     *
     * @return string
     */
    public function getQuoteSnapshot();

    /**
     * Get message
     *
     * @return string
     */
    public function getMessage();

    /**
     * Get unifaun shipping amount
     *
     * @return float|null
     */
    public function getUnifaunShippingAmount();

    /**
     * Get ingrid shipping amount
     *
     * @return float|null
     */
    public function getIngridShippingAmount();

    /**
     * Get "is_locked" flag
     *
     * @return bool
     */
    public function getIsLocked(): bool;

    /**
     * Get the time the quote was locked for a payment, null while it is not
     *
     * @return string|null
     */
    public function getLockedAt(): ?string;

    /**
     * Get the time Qliro validated the order, null while it has not
     *
     * @return string|null
     */
    public function getValidatedAt(): ?string;

    /**
     * Get the hash of the guest email the Qliro order was created with, null when it had none
     *
     * @return string|null
     */
    public function getGuestEmailHash(): ?string;

    /**
     * Set ID
     *
     * @param int $value
     * @return $this
     */
    public function setId($value);

    /**
     * Set "is_active" flag
     *
     * @var int $value
     * @return $this
     */
    public function setIsActive($value);

    /**
     * Set unique reference hash
     *
     * @var string $value
     * @return $this
     */
    public function setReference($value);

    /**
     * Set Magento quote ID
     *
     * @var int $value
     * @return $this
     */
    public function setQuoteId($value);

    /**
     * Set Magento order ID
     *
     * @var int $value
     * @return $this
     */
    public function setOrderId($value);

    /**
     * Set QliroOne order ID
     *
     * @var string $value
     * @return $this
     */
    public function setQliroOrderId($value);

    /**
     * Set QliroOne order status
     *
     * @var string $value
     * @return $this
     */
    public function setQliroOrderStatus($value);

    /**
     * Set client ip
     *
     * @var string $value
     * @return $this
     */
    public function setRemoteIp($value);

    /**
     * Set creation timestamp
     *
     * @var string $value
     * @return $this
     */
    public function setCreatedAt($value);

    /**
     * Set timestamp of last update
     *
     * @var string $value
     * @return $this
     */
    public function setUpdatedAt($value);

    /**
     * Set timestamp of when we start pending view, basically when qliro has placed the order
     *
     * @var string $value
     * @return $this
     */
    public function setPlacedAt($value);

    /**
     * Set hash reflecting qliro order
     *
     * @var string $value
     * @return $this
     */
    public function setQuoteSnapshot($value);

    /**
     * Set message
     *
     * @var string $value
     * @return $this
     */
    public function setMessage($value);

    /**
     * Set unifaun shipping amount
     *
     * @var float $value
     * @return $this
     */
    public function setUnifaunShippingAmount($value);

    /**
     * Set ingrid shipping amount
     *
     * @var float $value
     * @return $this
     */
    public function setIngridShippingAmount($value);

    /**
     * Set "is_locked" flag
     *
     * @param bool $value
     * @return LinkInterface
     */
    public function setIsLocked(bool $value): LinkInterface;

    /**
     * Set the time the quote was locked for a payment, null to clear it
     *
     * @param string|null $value
     * @return $this
     */
    public function setLockedAt(?string $value): LinkInterface;

    /**
     * Set the time Qliro validated the order, null to clear it
     *
     * @param string|null $value
     * @return $this
     */
    public function setValidatedAt(?string $value): LinkInterface;

    /**
     * Set the hash of the guest email the Qliro order was created with
     *
     * @param string|null $value
     * @return $this
     */
    public function setGuestEmailHash(?string $value): LinkInterface;
}
