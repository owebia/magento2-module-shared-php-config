<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

namespace Owebia\SharedPhpConfig\Controller\Adminhtml\Debug;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Filesystem;

class Clear extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    /**
     * Same access as the shipping methods configuration, where the debug log is enabled
     */
    public const ADMIN_RESOURCE = 'Magento_Shipping::carriers';

    /**
     * Declared here, set from the context: the inherited one belongs to the deprecated `Action`
     *
     * @var ResultFactory
     */
    protected $resultFactory;

    /**
     * @var Filesystem
     */
    private Filesystem $filesystem;

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param Filesystem $filesystem
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        Filesystem $filesystem
    ) {
        parent::__construct($context);
        $this->resultFactory = $context->getResultFactory();
        $this->filesystem = $filesystem;
    }

    /**
     * @return \Magento\Backend\Model\View\Result\Redirect
     */
    public function execute()
    {
        $writeInterface = $this->filesystem->getDirectoryWrite(DirectoryList::LOG);

        $writeInterface->writeFile('owebia_advancedsettingcore.log', '');

        /** @var \Magento\Backend\Model\View\Result\Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        return $resultRedirect->setPath('owebia_advancedsettingcore/debug/index');
    }
}
