<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Model;

/**
 * Limits the methods a configuration can call on the Magento object behind a SourceWrapper.
 *
 * Without it, a configuration could call any public method of a Magento object: save() or delete() a model,
 * run any SQL through getResource()->getConnection(), or call any PHP function through a method that takes
 * a callback (App\State::emulateAreaCode()). Only getters are allowed, never those leading to the
 * infrastructure, and a value that is part of the infrastructure is never handed to the configuration.
 *
 * Static on purpose: this security check must not be replaced or intercepted by a plugin.
 */
class SourceMethodGuard
{
    /**
     * Read-only methods by naming convention: getFoo(), isFoo(), hasFoo(), get_foo()…
     */
    private const ALLOWED_METHOD_PATTERN = '/^(get|is|has)[A-Z_0-9]/';

    /**
     * Getters that lead to the infrastructure (database, collections, object manager)
     */
    private const FORBIDDEN_METHOD_PATTERN = '/^get(Resource|ResourceCollection|Collection|Connection|Select'
        . '|ObjectManager|Filesystem)$/i';

    /**
     * Objects that give access to the database, the files or any class
     */
    private const INFRASTRUCTURE_TYPES = [
        \Magento\Framework\Model\ResourceModel\AbstractResource::class,
        \Magento\Framework\App\ResourceConnection::class,
        \Magento\Framework\DB\Adapter\AdapterInterface::class,
        \Magento\Framework\Data\Collection::class,
        \Magento\Framework\DB\Select::class,
        \Zend_Db_Statement_Interface::class,
        \PDO::class,
        \PDOStatement::class,
        \Magento\Framework\ObjectManagerInterface::class,
        \Magento\Framework\Filesystem::class,
        \Magento\Framework\Filesystem\Directory\ReadInterface::class,
        \Magento\Framework\App\Config\Storage\WriterInterface::class,
    ];

    /**
     * @param object|null $source
     * @param string $methodName
     * @return bool
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction
    public static function isMethodAllowed(?object $source, string $methodName): bool
    {
        return isset($source)
            && !static::isInfrastructure($source)
            && preg_match(self::ALLOWED_METHOD_PATTERN, $methodName)
            && !preg_match(self::FORBIDDEN_METHOD_PATTERN, $methodName);
    }

    /**
     * @param mixed $value
     * @return bool
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction
    public static function isInfrastructure($value): bool
    {
        if (!is_object($value)) {
            return false;
        }
        foreach (self::INFRASTRUCTURE_TYPES as $type) {
            if ($value instanceof $type) {
                return true;
            }
        }
        return false;
    }
}
