<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Controller\Adminhtml\Debug;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Owebia\SharedPhpConfig\Controller\Adminhtml\Debug\Clear;
use Owebia\SharedPhpConfig\Controller\Adminhtml\Debug\Index;
use PHPUnit\Framework\TestCase;

/**
 * The debug log holds customer quote data: only the roles allowed on the shipping methods configuration may read
 * or clear it, and clearing it is never a GET request.
 */
class AccessTest extends TestCase
{
    public function testIndexRequiresCarriersResource(): void
    {
        $this->assertSame('Magento_Shipping::carriers', Index::ADMIN_RESOURCE);
        $this->assertTrue(is_subclass_of(Index::class, HttpGetActionInterface::class));
    }

    public function testClearRequiresCarriersResourceAndPost(): void
    {
        $this->assertSame('Magento_Shipping::carriers', Clear::ADMIN_RESOURCE);
        $this->assertTrue(is_subclass_of(Clear::class, HttpPostActionInterface::class));
        $this->assertFalse(is_subclass_of(Clear::class, HttpGetActionInterface::class));
    }
}
