<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Model\FunctionProvider;

use Magento\Framework\Exception\LocalizedException;
use Owebia\SharedPhpConfig\Api\FunctionProviderInterface;
use Owebia\SharedPhpConfig\Api\ParserContextInterface;
use Owebia\SharedPhpConfig\Api\RequiresParserContextInterface;
use Owebia\SharedPhpConfig\Model\CallbackResolver;

class NativePhpFunctionProvider implements FunctionProviderInterface, RequiresParserContextInterface
{
    /**
     * Position of the callback argument of the allowed functions that take one
     *
     * @var int[]
     */
    private const CALLBACK_ARGUMENT_POSITIONS = [
        'array_filter' => 1,
        'array_map' => 0,
        'array_reduce' => 1,
    ];

    /**
     * @var ParserContextInterface|null
     */
    private ?ParserContextInterface $parserContext = null;

    /**
     * @var string[]
     */
    private $allowedFunctions = [
        // Math Functions
        'abs',
        'ceil',
        'floor',
        'max',
        'min',
        'round',
        // String Functions
        'explode',
        'implode',
        'strlen',
        'strpos',
        'strtolower',
        'strtoupper',
        'substr',
        // Multibyte String Functions
        'mb_strlen',
        'mb_strpos',
        'mb_strtolower',
        'mb_strtoupper',
        'mb_substr',
        // PCRE Functions
        'preg_match',
        'preg_replace',
        // Date/Time Functions
        'date',
        'strtotime',
        'time',
        // Array Functions
        'array_filter',
        'array_intersect',
        'array_key_exists',
        'array_keys',
        'array_map',
        'array_reduce',
        'array_search',
        'array_sum',
        'array_unique',
        'array_values',
        'count',
        'in_array',
        'range',
        // JSON Functions
        'json_decode',
        'json_encode',
    ];

    /**
     * @return string[]
     */
    public function getFunctions(): array
    {
        return $this->allowedFunctions;
    }

    /**
     * @param ParserContextInterface $parserContext
     */
    public function setParserContext(ParserContextInterface $parserContext): void
    {
        $this->parserContext = $parserContext;
    }

    /**
     * @param string $name
     * @param array $arguments
     * @return mixed
     * @throws LocalizedException
     */
    public function __call($name, $arguments)
    {
        if (!in_array($name, $this->allowedFunctions, true)) {
            throw new LocalizedException(__("Unknown function '%1'", $name));
        }
        $position = self::CALLBACK_ARGUMENT_POSITIONS[$name] ?? null;
        if (isset($position) && isset($arguments[$position])) {
            // A string or an array callback would call any PHP function: resolve it against the allowed functions
            $arguments[$position] = CallbackResolver::resolve(
                $this->parserContext ? $this->parserContext->getFunctionProviderPool() : null,
                $arguments[$position]
            );
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
        return call_user_func_array($name, $arguments);
    }
}
