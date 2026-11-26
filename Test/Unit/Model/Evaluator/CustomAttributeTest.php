<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Framework\Api\AbstractSimpleObject;
use Magento\Framework\Api\AttributeValue;
use Magento\Framework\Api\CustomAttributesDataInterface;
use Owebia\SharedPhpConfig\Model\Wrapper\SourceWrapper;

/**
 * Test custom attributes read as properties on a data object (e.g. the customer of the quote)
 */
class CustomAttributeTest extends AbstractTestCase
{
    /**
     * @param object|null $source
     * @param string $configuration
     * @return $this
     */
    private function parseWithCustomer(?object $source, string $configuration): self
    {
        $this->init();
        $this->parserContext->getRegistry()->register(
            'customer',
            new SourceWrapper($this->parserContext->getWrapperContext(), $source)
        );
        $this->append($configuration);
        return $this;
    }

    /**
     * @param array $customAttributes
     * @return object
     */
    private function createCustomer(array $customAttributes): object
    {
        // Stands for Magento\Customer\Api\Data\CustomerInterface
        return new class (['email' => 'test@example.com'], $customAttributes) extends AbstractSimpleObject implements
            CustomAttributesDataInterface
        {
            /**
             * @var AttributeValue[]
             */
            private array $customAttributes = [];

            public function __construct(array $data, array $customAttributes)
            {
                parent::__construct($data);
                foreach ($customAttributes as $code => $value) {
                    $this->setCustomAttribute($code, $value);
                }
            }

            public function getEmail()
            {
                return $this->_get('email');
            }

            public function getCustomAttribute($attributeCode)
            {
                return $this->customAttributes[$attributeCode] ?? null;
            }

            public function setCustomAttribute($attributeCode, $attributeValue)
            {
                $this->customAttributes[$attributeCode] = new AttributeValue([
                    AttributeValue::ATTRIBUTE_CODE => $attributeCode,
                    AttributeValue::VALUE => $attributeValue,
                ]);
                return $this;
            }

            public function getCustomAttributes()
            {
                return array_values($this->customAttributes);
            }

            public function setCustomAttributes(array $attributes)
            {
                return $this;
            }
        };
    }

    public function testFilledCustomAttribute()
    {
        $this->parseWithCustomer(
            $this->createCustomer(['my_custom_attribute' => '5']),
            '$a = $customer->my_custom_attribute; $b = $customer->email;'
        )
            ->assertVariableSame('$a', '5')
            ->assertVariableSame('$b', 'test@example.com');
    }

    public function testEmptyCustomAttribute()
    {
        $this->parseWithCustomer(
            $this->createCustomer([]),
            '$a = $customer->my_custom_attribute == 5 ? 1 : 2;'
        )
            ->assertVariableSame('$a', 2);
    }

    public function testGuest()
    {
        $this->parseWithCustomer(null, '$a = $customer->my_custom_attribute == 5 ? 1 : 2; $b = $customer->email;')
            ->assertVariableSame('$a', 2)
            ->assertVariableSame('$b', null);
    }
}
