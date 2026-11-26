<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Model;

use Closure;
use Magento\Framework\Exception\LocalizedException;
use Owebia\SharedPhpConfig\Api\FunctionProviderPoolInterface;

/**
 * Resolves a callback coming from a configuration.
 *
 * Only two kinds of callbacks are accepted: an anonymous function declared in the configuration,
 * or the name of a function available in the configuration (function provider pool).
 * Any other PHP callable (name of a PHP function outside the pool, [class, method] array…) is refused,
 * otherwise a configuration could call any PHP function, bypassing the list of allowed functions.
 *
 * Static on purpose: this security check must not be replaced or intercepted by a plugin.
 */
class CallbackResolver
{
    /**
     * @param FunctionProviderPoolInterface|null $pool
     * @param mixed $callback
     * @return Closure|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction
    public static function tryResolve(?FunctionProviderPoolInterface $pool, $callback): ?Closure
    {
        if ($callback instanceof Closure) {
            return $callback;
        }
        if (isset($pool) && is_string($callback) && $pool->functionExists($callback)) {
            return fn(...$arguments) => $pool->call($callback, $arguments);
        }
        return null;
    }

    /**
     * @param FunctionProviderPoolInterface|null $pool
     * @param mixed $callback
     * @return Closure
     * @throws LocalizedException
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction
    public static function resolve(?FunctionProviderPoolInterface $pool, $callback): Closure
    {
        $closure = static::tryResolve($pool, $callback);
        if (!isset($closure)) {
            throw new LocalizedException(
                __("Invalid callback: only an anonymous function or the name of an allowed function is accepted")
            );
        }
        return $closure;
    }
}
