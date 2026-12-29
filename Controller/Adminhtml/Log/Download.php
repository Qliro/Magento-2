<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Controller\Adminhtml\Log;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Qliro\QliroOne\Model\Config\Exporter;

/**
 * Downloads the module's logs or settings
 *
 * Extends the backend action: Magento checks the login, the permission and the URL key only there.
 */
class Download extends Action implements HttpGetActionInterface
{
    /**
     * @see _isAllowed()
     */
    public const ADMIN_RESOURCE = 'Qliro_QliroOne::log_download';

    /**
     * @param Context $context
     * @param FileFactory $fileFactory
     * @param Exporter $exporter
     */
    public function __construct(
        Context $context,
        private readonly FileFactory $fileFactory,
        private readonly Exporter $exporter
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResponseInterface|ResultInterface
     */
    public function execute()
    {
        try {
            $fileName = match ($this->getRequest()->getParam('type')) {
                'logs' => $this->exporter->getLogFiles(),
                'configs' => $this->exporter->getConfigs(),
                default => throw new LocalizedException(__('Unknown download type.')),
            };

            return $this->fileFactory->create(
                $fileName,
                [
                    'type' => 'filename',
                    'value' => sprintf('%s/%s', DirectoryList::LOG, $fileName),
                    'rm' => true
                ],
                DirectoryList::VAR_DIR
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage(
                $exception,
                __('An error occurred while trying to download the file. Please try again later.')
            );
        }

        return $this->resultRedirectFactory->create()
            ->setPath('adminhtml/system_config/edit', ['section' => 'payment']);
    }
}
