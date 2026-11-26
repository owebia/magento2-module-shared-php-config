<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Framework\Exception\LocalizedException;
use Owebia\SharedPhpConfig\Model\CallbackResolver;
use Owebia\SharedPhpConfig\Model\FunctionProvider\NativePhpFunctionProvider;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test callbacks: only anonymous functions and allowed functions can be called,
 * never a PHP function outside the list of allowed functions
 */
class CallbackTest extends AbstractTestCase
{
    /**
     * @param string $configuration
     * @return $this
     */
    private function parseWithNativeFunctions(string $configuration): self
    {
        $this->init();
        $this->parserContext->getFunctionProviderPool()->add(new NativePhpFunctionProvider(), 'native');
        $this->append($configuration);
        return $this;
    }

    public function testAnonymousFunctionCallback()
    {
        $this->parseWithNativeFunctions('$a = array_map(function ($v) { return $v * 2; }, [1, 2]);')
            ->assertVariableSame('$a', [2, 4]);
    }

    public function testAllowedFunctionCallback()
    {
        $this->parseWithNativeFunctions('$a = array_map("strtoupper", ["abc"]);')
            ->assertVariableSame('$a', ['ABC']);
    }

    public function testArrayFilterWithoutCallback()
    {
        $this->parseWithNativeFunctions('$a = array_values(array_filter([0, 1, 2]));')
            ->assertVariableSame('$a', [1, 2]);
    }

    public function testAllowedFunctionInVariable()
    {
        $this->parseWithNativeFunctions('$f = "strtoupper"; $a = $f("abc");')
            ->assertVariableSame('$a', 'ABC');
    }

    /**
     * @dataProvider forbiddenCallbackProvider
     * @param string $configuration
     */
    #[DataProvider('forbiddenCallbackProvider')]
    public function testForbiddenCallback(string $configuration)
    {
        // The parser keeps the error in the context: the variable is never assigned
        $this->parseWithNativeFunctions($configuration)
            ->assertVariableSame('$a', null);
    }

    public function testResolverRefusesPhpFunction()
    {
        $this->expectException(LocalizedException::class);
        CallbackResolver::resolve($this->parserContext->getFunctionProviderPool(), 'php_uname');
    }

    /**
     * strrev and php_uname are harmless but not allowed: they stand for any PHP function (system, exec…)
     *
     * @return array
     */
    public static function forbiddenCallbackProvider(): array
    {
        return [
            'array_map' => ['$a = array_map("strrev", ["abc"]);'],
            'array_filter' => ['$a = array_filter(["abc"], "php_uname");'],
            'array_reduce' => ['$a = array_reduce(["abc"], "php_uname", "");'],
            'variable call' => ['$f = "php_uname"; $a = $f("s");'],
            'array item call' => ['$o = ["f" => "php_uname"]; $a = $o->f("s");'],
            'static method' => ['$a = array_map(["DateTime", "createFromFormat"], ["Y"], ["2026"]);'],
        ];
    }
}
