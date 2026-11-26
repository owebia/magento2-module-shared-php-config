<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Owebia\SharedPhpConfig\Model\Evaluator;
use Owebia\SharedPhpConfig\Model\FunctionProviderPool;
use Owebia\SharedPhpConfig\Model\Parser;
use Owebia\SharedPhpConfig\Model\ParserContext;
use Owebia\SharedPhpConfig\Logger\ParserDebugLogger;
use Owebia\SharedPhpConfig\Model\Registry;
use Owebia\SharedPhpConfig\Model\Wrapper\SourceWrapper;
use Owebia\SharedPhpConfig\Model\WrapperContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

abstract class AbstractTestCase extends TestCase
{
    /**
     * @var string
     */
    protected $config = '';

    /**
     * @var Parser
     */
    protected Parser $parser;

    /**
     * @var ParserContext
     */
    protected ParserContext $parserContext;

    protected function setUp(): void
    {
        $this->init();
    }

    /**
     * @return $this
     */
    protected function init(): self
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $wrapperContext = $this->newWrapperContext($objectManager);
        $objectManager->method('create')
            ->willReturnCallback(function ($type, $args) use ($wrapperContext) {
                // The cache of each wrapper: a real DataObject, a wrapper here would create its own cache endlessly
                if (is_a($type, DataObject::class, true)) {
                    return new $type($args['data'] ?? []);
                }
                return new SourceWrapper($wrapperContext, $args['data'] ?? null);
            });
        $this->parserContext = new ParserContext($wrapperContext, new Registry(), new FunctionProviderPool());
        $this->parser = $this->newParser($wrapperContext);
        $this->config = '';
        return $this;
    }

    /**
     * Wrapper context of the tests: services unused by the evaluation are stubs
     */
    protected function newWrapperContext(ObjectManagerInterface $objectManager): WrapperContext
    {
        return new WrapperContext(
            $this->createStub(Escaper::class),
            $objectManager,
            $this->createStub(BackendAuthSession::class)
        );
    }

    /**
     * Parser of the tests: services unused by the evaluation are stubs
     */
    protected function newParser(WrapperContext $wrapperContext): Parser
    {
        return new Parser(
            $this->createStub(Escaper::class),
            new Evaluator($this->createStub(Escaper::class), $wrapperContext),
            new \PhpParser\ParserFactory(),
            $this->createStub(ParserDebugLogger::class),
            $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * @param string $configuration
     * @return $this
     */
    protected function parse(string $configuration): self
    {
        $this->init();
        $this->append($configuration);
        return $this;
    }

    /**
     * @param string $configuration
     * @return $this
     */
    protected function append(string $configuration): self
    {
        $this->config .= $configuration . "\n";
        $this->parser->parse($this->parserContext, $configuration);
        return $this;
    }

    /**
     * @return $this
     */
    protected function dump(): self
    {
        print_r("\n" . $this->config);
        print_r($this->parserContext->getRegistry());
        return $this;
    }

    /**
     * @param string $variableName
     * @param mixed $value
     * @return $this
     */
    protected function assertVariableSame(string $variableName, $value): self
    {
        $this->assertSame(
            $this->parserContext->getRegistry()->getGlobal(ltrim($variableName, '$')),
            $value
        );
        return $this;
    }
}
