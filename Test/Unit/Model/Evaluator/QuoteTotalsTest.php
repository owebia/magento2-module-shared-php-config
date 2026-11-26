<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Quote\Model\Quote as QuoteModel;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Tax\Model\Config as TaxConfig;
use Owebia\SharedPhpConfig\Model\Wrapper\Quote as QuoteWrapper;
use Owebia\SharedPhpConfig\Model\Wrapper\Request as RequestWrapper;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * Test the totals of the quote while the rates are collected: those of the quote are from the previous collect
 */
#[AllowMockObjectsWithoutExpectations]
class QuoteTotalsTest extends AbstractTestCase
{
    /**
     * @param array|null $addressData null when the address of the items is unknown
     * @param string $configuration
     * @return $this
     */
    private function parseWithQuote(?array $addressData, string $configuration): self
    {
        $this->init();
        $wrapperContext = $this->parserContext->getWrapperContext();

        // Totals of the previous collect
        $quote = $this->getMockBuilder(QuoteModel::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $quote->setData(['subtotal' => 100, 'base_subtotal' => 100, 'subtotal_with_discount' => 90]);

        // Totals already set by the subtotal and discount collectors
        $address = null;
        if ($addressData !== null) {
            $address = $this->getMockBuilder(QuoteAddress::class)->disableOriginalConstructor()->onlyMethods([])
                ->getMock();
            $address->setData($addressData);
        }

        $item = $this->getMockBuilder(QuoteItem::class)->disableOriginalConstructor()
            ->onlyMethods(['getQuote', 'getAddress'])->getMock();
        $item->method('getQuote')->willReturn($quote);
        $item->method('getAddress')->willReturn($address);

        $request = new RateRequest(['all_items' => [$item]]);
        $requestWrapper = new RequestWrapper($wrapperContext, $request);
        $this->parserContext->getRegistry()->register(
            'quote',
            new QuoteWrapper($this->createStub(TaxConfig::class), $wrapperContext, $requestWrapper, $quote)
        );
        $this->append($configuration);
        return $this;
    }

    public function testTotalsOfTheRatedAddress()
    {
        $this->parseWithQuote(
            ['subtotal' => 120, 'base_subtotal' => 120, 'subtotal_with_discount' => 100],
            '$a = $quote->subtotal; $b = $quote->base_subtotal; $c = $quote->subtotal_with_discount;'
        )
            ->assertVariableSame('$a', 120)
            ->assertVariableSame('$b', 120)
            ->assertVariableSame('$c', 100);
    }

    public function testQuoteTotalWhenNotOnTheAddress()
    {
        $this->parseWithQuote(['subtotal' => 120], '$a = $quote->subtotal_with_discount;')
            ->assertVariableSame('$a', 90);
    }

    public function testQuoteTotalsWithoutAddress()
    {
        $this->parseWithQuote(null, '$a = $quote->subtotal;')
            ->assertVariableSame('$a', 100);
    }
}
