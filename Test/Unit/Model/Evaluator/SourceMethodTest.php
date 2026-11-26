<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Framework\DataObject;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Owebia\SharedPhpConfig\Model\SourceMethodGuard;
use Owebia\SharedPhpConfig\Model\Wrapper\SourceWrapper;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test methods called on the Magento object behind a SourceWrapper:
 * getters only, never the infrastructure (database, collections, object manager)
 */
#[AllowMockObjectsWithoutExpectations]
class SourceMethodTest extends AbstractTestCase
{
    /**
     * @var DataObject
     */
    private DataObject $model;

    /**
     * @param string $configuration
     * @return $this
     */
    private function parseWithModel(string $configuration): self
    {
        $this->init();
        $resource = $this->createMock(AbstractResource::class);
        // Stands for a Magento model: a getter, a write, the resource and a method that calls a callback
        $this->model = new class (['weight' => 2], $resource) extends DataObject {
            /**
             * @var AbstractResource
             */
            private $resource;

            public function __construct(array $data, $resource)
            {
                parent::__construct($data);
                $this->resource = $resource;
            }

            public function getDoubleWeight()
            {
                return $this->getData('weight') * 2;
            }

            public function save()
            {
                $this->setData('saved', true);
                return $this;
            }

            public function getResource()
            {
                return $this->resource;
            }

            public function getStorage()
            {
                return $this->resource;
            }

            public function emulate($callback)
            {
                return $callback('s');
            }
        };
        $this->parserContext->getRegistry()->register(
            'model',
            new SourceWrapper($this->parserContext->getWrapperContext(), $this->model)
        );
        $this->append($configuration);
        return $this;
    }

    public function testPropertyAndGetter()
    {
        $this->parseWithModel('$a = $model->weight; $b = $model->getDoubleWeight(); $c = $model->getWeight();')
            ->assertVariableSame('$a', 2)
            ->assertVariableSame('$b', 4)
            ->assertVariableSame('$c', 2);
    }

    /**
     * @dataProvider forbiddenMethodProvider
     * @param string $configuration
     */
    #[DataProvider('forbiddenMethodProvider')]
    public function testForbiddenMethod(string $configuration)
    {
        // The parser keeps the error in the context: the variable is never assigned
        $this->parseWithModel($configuration)
            ->assertVariableSame('$a', null);
        $this->assertNull($this->model->getData('saved'));
    }

    /**
     * @return array
     */
    public static function forbiddenMethodProvider(): array
    {
        return [
            'write' => ['$a = $model->save();'],
            'callback' => ['$a = $model->emulate("php_uname");'],
            'resource' => ['$a = $model->getResource();'],
            'resource, other case' => ['$a = $model->GETRESOURCE();'],
            'resource behind another getter' => ['$a = $model->getStorage();'],
        ];
    }

    public function testGuard()
    {
        $source = new DataObject();
        $this->assertTrue(SourceMethodGuard::isMethodAllowed($source, 'getShippingAddress'));
        $this->assertTrue(SourceMethodGuard::isMethodAllowed($source, 'isVirtual'));
        $this->assertTrue(SourceMethodGuard::isMethodAllowed($source, 'hasItems'));
        $this->assertFalse(SourceMethodGuard::isMethodAllowed($source, 'getConnection'));
        $this->assertFalse(SourceMethodGuard::isMethodAllowed($source, 'getCollection'));
        $this->assertFalse(SourceMethodGuard::isMethodAllowed($source, 'delete'));
        $this->assertFalse(SourceMethodGuard::isMethodAllowed($source, 'issue'));
        $this->assertFalse(SourceMethodGuard::isMethodAllowed(
            $this->createMock(AbstractResource::class),
            'getIdFieldName'
        ));
    }
}
