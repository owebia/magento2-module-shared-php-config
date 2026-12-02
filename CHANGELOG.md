
# Changelog

Module: `owebia/magento2-module-shared-php-config`

### 6.2.0 (Dec 2, 2026)
- ⚠️ breaking: requires PHP 8.2 or later (Magento 2.4.7+)
- chore: remove unused code

### 6.1.8 (Nov 27, 2026)
- chore: replace deprecated Magento calls

### 6.1.7 (Nov 26, 2026)
- ✨ strings with variables in the configuration (`"price: $a"`, `"{$item->sku}"`)
- improve log and debug messages: in English whatever the locale of the admin

### 6.1.6 (Nov 26, 2026)
- 🔒 security (admin): a callback of the configuration can no longer be any PHP function
- 🔒 security (admin): only getters on Magento objects (`get*`, `is*`, `has*`), no database access (`save()`…)
- 🔒 security (admin): the debug log viewer requires the shipping methods permission
- 🔒 security (storefront): a failing statement no longer shows its stack trace at the checkout (logged instead)
- fix `$quote->subtotal` and `subtotal_with_discount` one collect late (and summed in multishipping)
- fix `isBackendOrder()` of wrappers: it read a property that does not exist
- fix a PHP error in a statement (`max([])`, division by zero) removing every shipping method
- fix array key with a null value seen as undefined (« Undefined index »)
- fix custom attributes of a data object (`$customer->my_custom_attribute`) always null
- fix null array key failing even behind `??` or `isset()` with PHP 8.5
- fix property access on an object cast from an array: `((object)$array)->key` returned null
- chore: fix unit tests for PHPUnit 10+
- chore: replace deprecated Magento calls

### 6.1.5 (Jun 24, 2026)
- add support for PHP 8.5
- update compatibility with magento 2.4.9

### 6.1.4 (Aug 20, 2025)
- fix `ArrayWrapper` class should implement `IteratorAggregate` to allow usage in `foreach` (thanks to Yonn T.)

### 6.1.3 (Jun 4, 2025)
- fix NOT LOGGED IN customer group retrieval

### 6.1.2 (May 2, 2025)
- fix Declaration of Owebia\SharedPhpConfig\Logger\Handler::write(array $record): void must be compatible with Magento\Framework\Logger\Handler\Base::write(Monolog\LogRecord $record): void
- fix unexpected totals recalculation on quote retrieval

### 6.1.1 (Feb 7, 2025)
- fix display help icon on configuration field only when available

### 6.1.0 (Aug 22, 2024)
- fix compatibility with magento 2.4.7-p1
- add support for nikic/php-parser ^5.0.0
- drop support for nikic/php-parser <4.18

### 6.0.3 (Apr 24, 2024)
- add support for PHP 8.3 & PHP 8.4
- fix PHP 8.4 compatibility warnings: Implicitly marking a parameter as nullable is deprecated since PHP 8.4
- fix Magento2 coding standard warnings: Comment block is missing

### 6.0.2 (Aug 2, 2023)
- fix TypeError: Owebia\SharedPhpConfig\Model\Wrapper\ArrayWrapper::loadData(): Argument #1 ($key) must be of type string, int given

### 6.0.1 (May 26, 2023)
- add support for PHP 8.2
- ⚠️ breaking changes:
  - drop support for PHP < 7.4
  - drop support for Magento < 2.2
  - internal classes refactored
- ✨ new api:
  - `Api\FunctionProviderInterface`
  - `Api\FunctionProviderPoolInterface`
  - `Api\ParserContextInterface`
  - `Api\ParserInterface`
  - `Api\RegistryInterface`
  - `Api\RequiresParserContextInterface`
- improve code quality:
  - add php doc
  - type enforced
  - use modern syntax
  - reduce class dependencies

### 3.0.8 (Apr 28, 2023)
- add support for PHP 8.2

### 3.0.7 (Apr 15, 2022)
- apply Magento2 coding standard

### 3.0.6 (Apr 15, 2022)
- apply PSR-12 coding standard
- use `bool` instead of `boolean` in PHPDoc
- fix constant declaration and usage
- fix signature mismatch errors while keeping backward compatibility
- drop support for PHP versions 5.5, 5.6 & 7.0
- add support for PHP versions 8.0 & 8.1
- fix phpunit compatibility

### 3.0.5 (Sep 17, 2021)
- use `present` as copyright ending year

### 3.0.4 (May 14, 2021)
- add changelog

### 3.0.3 (Sep 9, 2020)
- fix misspelled variables

### 3.0.2 (Sep 9, 2020)
- fix [#84](https://github.com/owebia/magento2-module-advanced-shipping/issues/84): category name retrieval issue

### 3.0.1 (Aug 20, 2020)
- add Magento 2.4.0 & PHP 7.4 support

### 3.0.0 (May 22, 2020)
- add experimental subtotal incl and excl tax calculation
- remove the copyright year from file headers
- improve translations
- improve code quality
- fix [#78](https://github.com/owebia/magento2-module-advanced-shipping/issues/78): can't access to `$app` methods
- rename module from `Owebia_AdvancedSettingCore` to `Owebia_SharedPhpConfig`
