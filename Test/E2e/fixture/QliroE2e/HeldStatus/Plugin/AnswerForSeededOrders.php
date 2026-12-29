<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace QliroE2e\HeldStatus\Plugin;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Qliro\QliroOne\Api\Client\MerchantInterface;
use Qliro\QliroOne\Api\Data\QliroOrderInterface;
use Qliro\QliroOne\Model\ContainerMapper;

/**
 * Qliro does not know a seeded order, so the status a test leaves in var/qliro-e2e-status/<Qliro order id>
 * is the one it "holds". The file can hold the whole order as JSON too. Any other order is read from Qliro.
 */
class AnswerForSeededOrders
{
    /**
     * @param Filesystem $filesystem
     * @param ContainerMapper $mapper
     */
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly ContainerMapper $mapper
    ) {
    }

    /**
     * @param MerchantInterface $subject
     * @param callable $proceed
     * @param int $qliroOrderId
     * @param string|null $profile
     * @return QliroOrderInterface
     */
    public function aroundGetOrder(MerchantInterface $subject, callable $proceed, $qliroOrderId, $profile = null)
    {
        $var = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);
        $file = 'qliro-e2e-status/' . (int)$qliroOrderId;

        if (!$var->isExist($file)) {
            return $proceed($qliroOrderId, $profile);
        }

        $answer = trim($var->readFile($file));
        $order = json_decode($answer, true) ?? ['CustomerCheckoutStatus' => $answer];

        return $this->mapper->fromArray(['OrderId' => (int)$qliroOrderId] + $order, QliroOrderInterface::class);
    }
}
