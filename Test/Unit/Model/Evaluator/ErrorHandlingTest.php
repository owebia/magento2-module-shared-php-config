<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use Owebia\SharedPhpConfig\Logger\ParserDebugLogger;
use Owebia\SharedPhpConfig\Model\Evaluator;
use Owebia\SharedPhpConfig\Model\Parser;
use Owebia\SharedPhpConfig\Model\ParserContext;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A statement that fails is skipped without stopping the configuration nor showing details to the customer,
 * and array keys behave as in PHP (null key, key with a null value)
 */
#[AllowMockObjectsWithoutExpectations]
class ErrorHandlingTest extends AbstractTestCase
{
    /**
     * Errors added to the context (shown at the checkout)
     *
     * @return string[]
     */
    private function getErrors(): array
    {
        $property = new \ReflectionProperty(ParserContext::class, 'errors');
        return $property->isInitialized($this->parserContext) ? $property->getValue($this->parserContext) : [];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function phpErrorProvider(): array
    {
        return [
            'max of an empty array (ValueError)' => ['$a = max([]);'],
            'division by zero (DivisionByZeroError)' => ['$a = 1 / 0;'],
            'modulo by zero (DivisionByZeroError)' => ['$a = 1 % 0;'],
        ];
    }

    /**
     * An \Error of PHP stopped the evaluation of the whole configuration: no shipping method at all
     *
     * @param string $failingStatement
     */
    #[DataProvider('phpErrorProvider')]
    public function testPhpErrorSkipsOnlyItsStatement(string $failingStatement): void
    {
        $this->parse('$before = 1;' . "\n" . $failingStatement . "\n" . '$after = 2;')
            ->assertVariableSame('$before', 1)
            ->assertVariableSame('$after', 2);
        $this->assertCount(1, $this->getErrors());
    }

    /**
     * The trace of the exception (paths of the server) was shown to the customer at the checkout
     */
    public function testErrorShownWithoutDetails(): void
    {
        $this->parse('$a = 1 / 0;');
        $this->assertSame(['Error in the shipping configuration'], $this->getErrors());
    }

    public function testUndefinedIndexSkipsOnlyItsStatement(): void
    {
        $this->parse(<<<'CONFIG'
            $prices = ['standard' => 5];
            $a = $prices['express'];
            $b = $prices['standard'];
            CONFIG)
            ->assertVariableSame('$b', 5);
        $this->assertSame(['Error in the shipping configuration'], $this->getErrors());
    }

    /**
     * A null key is '' as in PHP; PHP 8.5 deprecates it and the deprecation stopped the statement,
     * even behind ?? or isset() (e.g. no coupon code)
     */
    public function testNullKey(): void
    {
        $this->parse(<<<'CONFIG'
            $coupon = null;
            $a = ['TEST10' => 5][$coupon] ?? 7.5;
            $prices = ['' => 1, 'standard' => 5];
            $b = isset($prices[$coupon]);
            $c = $prices[$coupon];
            $d = isset(['standard' => 5][$coupon]);
            CONFIG)
            ->assertVariableSame('$a', 7.5)
            ->assertVariableSame('$b', true)
            ->assertVariableSame('$c', 1)
            ->assertVariableSame('$d', false);
        $this->assertSame([], $this->getErrors());
    }

    public function testBoolAndIntegralFloatKeys(): void
    {
        $this->parse(<<<'CONFIG'
            $list = ['zero', 'one', 'two'];
            $a = $list[true];
            $b = $list[false];
            $c = $list[2.0];
            CONFIG)
            ->assertVariableSame('$a', 'one')
            ->assertVariableSame('$b', 'zero')
            ->assertVariableSame('$c', 'two');
    }

    /**
     * A key with a null value exists: its value is null, not an undefined index
     */
    public function testKeyWithANullValue(): void
    {
        $this->parse(<<<'CONFIG'
            $zone = ['title' => null, 'price' => 5];
            $a = $zone['title'] ? $zone['title'] : 'Test';
            $b = $zone['title'] ?? 'Default';
            $c = isset($zone['title']);
            CONFIG)
            ->assertVariableSame('$a', 'Test')
            ->assertVariableSame('$b', 'Default')
            ->assertVariableSame('$c', false);
        $this->assertSame([], $this->getErrors());
    }

    /**
     * Assignment: a null key is '' (it appended before), [] appends
     */
    public function testAssignmentKeys(): void
    {
        $this->parse(<<<'CONFIG'
            $key = null;
            $a = [];
            $a[$key] = 1;
            $a[] = 2;
            $a[] = 3;
            $b = [];
            $b[][] = 'x';
            $b[][] = 'y';
            CONFIG)
            ->assertVariableSame('$a', ['' => 1, 0 => 2, 1 => 3])
            ->assertVariableSame('$b', [['x'], ['y']]);
    }

    /**
     * The log is read by the integrator: in English whatever the locale (one message translated next to one in
     * English was confusing); the customer still gets the translated « Error in the shipping configuration »
     */
    public function testLogInEnglishWhateverTheLocale(): void
    {
        $logged = [];
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function ($message) use (&$logged) {
            $logged[] = $message;
        });
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $wrapperContext = $this->newWrapperContext($objectManager);
        $this->parser = new Parser(
            $this->createStub(Escaper::class),
            new Evaluator($this->createStub(Escaper::class), $wrapperContext),
            new \PhpParser\ParserFactory(),
            $this->createStub(ParserDebugLogger::class),
            $logger
        );
        $renderer = Phrase::getRenderer();
        Phrase::setRenderer(new class implements RendererInterface {
            public function render(array $source, array $arguments)
            {
                return 'TRADUIT';
            }
        });
        try {
            $this->parser->parse($this->parserContext, '$a = unknown_function();');
        } finally {
            Phrase::setRenderer($renderer);
        }
        $this->assertCount(1, $logged);
        $this->assertStringContainsString("Unknown function 'unknown_function'", $logged[0]);
        $this->assertStringNotContainsString('TRADUIT', $logged[0]);
    }
}
