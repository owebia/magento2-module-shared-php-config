<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Product\Configuration;
use Magento\Catalog\Model\Product;
use Magento\Framework\Api\AbstractSimpleObject;
use Magento\Framework\Api\AttributeValue;
use Magento\Framework\Api\CustomAttributesDataInterface;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use Magento\Inventory\Model\SourceItem;
use Magento\InventoryApi\Api\GetSourceItemsBySkuInterface;
use Magento\Quote\Model\Quote as QuoteModel;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Owebia\SharedPhpConfig\Model\Evaluator;
use Owebia\SharedPhpConfig\Model\FunctionProvider\NativePhpFunctionProvider;
use Owebia\SharedPhpConfig\Model\FunctionProviderPool;
use Owebia\SharedPhpConfig\Model\Parser;
use Owebia\SharedPhpConfig\Model\ParserContext;
use Owebia\SharedPhpConfig\Model\Registry;
use Owebia\SharedPhpConfig\Model\Wrapper;
use Owebia\SharedPhpConfig\Model\Wrapper\SourceWrapper;
use Owebia\SharedPhpConfig\Model\WrapperContext;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Patterns found in shipping configurations written by merchants, rewritten as minimal synthetic snippets.
 *
 * The cart is made of Magento quote items wrapped as in a real rate request: `QuoteItem` wrapper (custom options),
 * `Product` wrapper (attribute texts, inventory source items), with the guards on the Magento objects
 * (only allowed callbacks, getters only).
 */
#[AllowMockObjectsWithoutExpectations]
class RealWorldPatternsTest extends AbstractTestCase
{
    /**
     * Default cart: item data, `product` holds the product data
     */
    private const CART = [
        [
            'item_id' => 1, 'qty' => 2, 'price' => 10, 'weight' => 1.5,
            'product' => ['sku' => 'TEST-1', 'weight' => 1.5, 'category_ids' => [3], 'test_flag' => 'Yes'],
        ],
        [
            'item_id' => 2, 'qty' => 1, 'price' => 30, 'weight' => 4,
            'product' => ['sku' => 'TEST-2', 'weight' => 4, 'category_ids' => [3, 4], 'test_flag' => 'No'],
        ],
        [
            'item_id' => 3, 'qty' => 3, 'price' => 5, 'weight' => 0.5,
            'product' => ['sku' => 'TEST-3', 'weight' => 0.5, 'category_ids' => [], 'test_flag' => 'Yes'],
        ],
    ];

    /**
     * @var WrapperContext
     */
    private WrapperContext $wrapperContext;

    /**
     * Services returned by the object manager (`get`)
     *
     * @var array
     */
    private array $services = [];

    /**
     * Source items by SKU: [[source code, quantity], …]
     *
     * @var array
     */
    private array $sourceItems = [];

    /**
     * Same as the parent, but the quote items and products get their real wrappers
     *
     * @return $this
     */
    protected function init(): self
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $this->wrapperContext = $this->newWrapperContext($objectManager);
        $productConfig = $this->createStub(Configuration::class);
        $productConfig->method('getCustomOptions')
            ->willReturnCallback(fn($item) => $item->getData('test_options') ?? []);
        $objectManager->method('create')
            ->willReturnCallback(function ($type, $args) use ($productConfig) {
                $data = $args['data'] ?? null;
                if (is_a($type, DataObject::class, true)) {
                    return new $type($data ?? []);
                } elseif ($type === Wrapper\QuoteItem::class) {
                    return new Wrapper\QuoteItem($productConfig, $this->wrapperContext, $data);
                } elseif ($type === Wrapper\Product::class) {
                    $productRepository = $this->createStub(ProductRepositoryInterface::class);
                    return new Wrapper\Product($productRepository, $this->wrapperContext, $data);
                }
                return new SourceWrapper($this->wrapperContext, $data);
            });
        $objectManager->method('get')
            ->willReturnCallback(fn($type) => $this->services[$type] ?? null);

        $this->parserContext = new ParserContext($this->wrapperContext, new Registry(), new FunctionProviderPool());
        $this->parserContext->getFunctionProviderPool()->add(new NativePhpFunctionProvider(), 'native');
        $this->parser = $this->newParser($this->wrapperContext);
        $this->config = '';
        return $this;
    }

    /**
     * @param string $configuration
     * @param array $cart Data of each item, see CART
     * @param array $request Data of the rate request
     * @return $this
     */
    private function parseCart(string $configuration, array $cart = self::CART, array $request = []): self
    {
        $this->init();
        $this->registerRequest($cart, $request);
        $this->append($configuration);
        return $this;
    }

    /**
     * @param array $cart
     * @param array $request
     */
    private function registerRequest(array $cart, array $request): void
    {
        $getSourceItems = $this->createStub(GetSourceItemsBySkuInterface::class);
        $getSourceItems->method('execute')
            ->willReturnCallback(fn($sku) => array_map(
                fn(array $source) => $this->newSourceItem($sku, $source[0], $source[1]),
                $this->sourceItems[$sku] ?? []
            ));
        $this->services[GetSourceItemsBySkuInterface::class] = $getSourceItems;

        $items = array_map(fn(array $data) => $this->newQuoteItem($data), $cart);
        $this->parserContext->getRegistry()->register('request', new Wrapper\Request(
            $this->wrapperContext,
            new RateRequest(['all_items' => $items] + $request)
        ));
    }

    /**
     * @param array $data
     * @return QuoteItem
     */
    private function newQuoteItem(array $data): QuoteItem
    {
        $productData = $data['product'] ?? [];
        $attributeTexts = $productData['texts'] ?? [];
        unset($productData['texts']);
        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()
            ->onlyMethods(['getAttributes', 'getAttributeText', 'getSku'])->getMock();
        $product->method('getAttributes')->willReturn([]);
        $product->method('getSku')->willReturnCallback(fn() => $product->getData('sku'));
        $product->method('getAttributeText')->willReturnCallback(fn($code) => $attributeTexts[$code] ?? false);
        $product->setData($productData);

        $item = $this->getMockBuilder(QuoteItem::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $item->setData(['product' => $product] + $data);
        return $item;
    }

    /**
     * @param string $sku
     * @param string $sourceCode
     * @param float $quantity
     * @return SourceItem
     */
    private function newSourceItem(string $sku, string $sourceCode, float $quantity): SourceItem
    {
        $sourceItem = $this->getMockBuilder(SourceItem::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $sourceItem->setData(['sku' => $sku, 'source_code' => $sourceCode, 'quantity' => $quantity, 'status' => 1]);
        return $sourceItem;
    }

    /**
     * @param string $name
     * @param mixed $source
     */
    private function registerSource(string $name, $source): void
    {
        $this->parserContext->getRegistry()->register($name, new SourceWrapper($this->wrapperContext, $source));
    }

    /**
     * Stands for Magento\Customer\Api\Data\CustomerInterface: id and custom attributes
     *
     * @param int|null $id
     * @param array $customAttributes
     * @return object
     */
    private function newCustomer(?int $id, array $customAttributes): object
    {
        return new class (['id' => $id], $customAttributes) extends AbstractSimpleObject implements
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

            public function getId()
            {
                return $this->_get('id');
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

    /**
     * Weight table in a closure stored in a variable, rows read by a nested closure inheriting `$request`
     *
     * @param float $weight
     * @param mixed $expected
     */
    #[DataProvider('weightTableProvider')]
    public function testWeightTableClosure(float $weight, $expected)
    {
        $this->parseCart(
            <<<'CONFIG'
                $table = function ($rows) use ($request) {
                    return array_reduce($rows, function ($carry, $row) use ($request) {
                        if (isset($carry)) return $carry;
                        if (isset($row[0]) && ($request->package_weight <= $row[0] || $row[0] == "*")) {
                            $carry = $row[1];
                        }
                        return $carry;
                    });
                };
                $a = $table([[1, 5], [5, 10], ["*", 20]]);
                $b = $table([[1, 5], [5, 10]]);
                CONFIG,
            self::CART,
            ['package_weight' => $weight]
        )
            ->assertVariableSame('$a', $expected)
            ->assertVariableSame('$b', $expected === 20 ? null : $expected);
    }

    /**
     * @return array
     */
    public static function weightTableProvider(): array
    {
        return [
            'empty cart' => [0.0, 5],
            'below the first limit' => [0.5, 5],
            'on the first limit' => [1.0, 5],
            'second row' => [3.0, 10],
            'above every limit, wildcard' => [12.0, 20],
        ];
    }

    /**
     * Value handed to a nested closure through a global variable (closures without `use`)
     */
    public function testWeightTableWithGlobalVariable()
    {
        $this->parseCart(
            <<<'CONFIG'
                $tmpWeight = null;
                $weightMap = function ($weight, $map) {
                    global $tmpWeight;
                    $tmpWeight = $weight;
                    return array_reduce($map, function ($carry, $row) {
                        global $tmpWeight;
                        if (isset($carry)) return $carry;
                        if (isset($row[0]) && ($tmpWeight <= $row[0] || $row[0] == "*")) {
                            $carry = $row[1];
                        }
                        return $carry;
                    });
                };
                $a = $weightMap(0.4, [[0.5, 6], [1, 8]]);
                $b = $weightMap(0.8, [[0.5, 6], [1, 8]]);
                $c = $weightMap(3, [[0.5, 6], [1, 8]]);
                CONFIG
        )
            ->assertVariableSame('$a', 6)
            ->assertVariableSame('$b', 8)
            ->assertVariableSame('$c', null)
            ->assertVariableSame('$tmpWeight', 3);
    }

    /**
     * Several globals declared at once in a callback of array_filter and array_map
     */
    public function testCategoryIdsInGlobalVariables()
    {
        $this->parseCart(
            <<<'CONFIG'
                $catA = 3;
                $catB = 4;
                $a = count(array_filter($request->all_items, function ($item) {
                    global $catA, $catB;
                    return count(array_intersect($item->product->category_ids, [$catA, $catB])) == 0;
                }));
                $b = array_sum(array_map(function ($item) {
                    global $catB;
                    return in_array($catB, $item->product->category_ids) ? $item->product->weight * $item->qty : 0;
                }, $request->all_items));
                CONFIG
        )
            ->assertVariableSame('$a', 1)
            ->assertVariableSame('$b', 4);
    }

    /**
     * A closure given as argument to another closure and called through its parameter
     */
    public function testClosurePassedAsArgument()
    {
        $this->parseCart(
            <<<'CONFIG'
                $countQty = function ($fn) use ($request) {
                    return array_sum(array_map(function ($item) use ($fn) {
                        return $fn($item) ? $item->qty : 0;
                    }, $request->all_items ?? []));
                };
                $a = $countQty(function ($item) { return $item->product->test_flag == "Yes"; });
                $extract = function ($filterFn) {
                    global $request;
                    $price = 0;
                    $weight = 0;
                    foreach ($request->all_items as $item) {
                        if ($filterFn($item)) {
                            $price = $price + $item->price * $item->qty;
                            $weight = $weight + $item->weight * $item->qty;
                        }
                    }
                    return ["price" => $price, "weight" => $weight];
                };
                $b = $extract(function ($item) { return in_array(3, $item->product->category_ids); });
                $c = $a <= 0 ? 0 : ($a <= 2 ? 10 : ($a <= 4 ? 20 : ($a - 4) * 5 + 20));
                CONFIG
        )
            ->assertVariableSame('$a', 5)
            ->assertVariableSame('$b', ['price' => 50, 'weight' => 7.0])
            ->assertVariableSame('$c', 25);
    }

    /**
     * A closure inheriting another closure (`use ($table)`)
     */
    public function testClosureUsingAnotherClosure()
    {
        $configuration = <<<'CONFIG'
            $table = function ($value, $rows) {
                return array_reduce($rows, function ($carry, $row) use ($value) {
                    if (isset($carry)) return $carry;
                    if (isset($row[0]) && ($value <= $row[0] || $row[0] == "*")) {
                        $carry = $row[1];
                    }
                    return $carry;
                });
            };
            $byValue = function ($rows) use ($request, $table) {
                return $table($request->package_value, $rows);
            };
            $a = $byValue([[99.99, 10], ["*", 0]]);
            CONFIG;
        $this->parseCart($configuration, self::CART, ['package_value' => 50])
            ->assertVariableSame('$a', 10);
        $this->parseCart($configuration, self::CART, ['package_value' => 150])
            ->assertVariableSame('$a', 0);
    }

    /**
     * Pickup only when every item is in a category: quantity in the category equals the total quantity
     */
    public function testAllItemsInCategory()
    {
        $configuration = <<<'CONFIG'
            $total = array_sum(array_map(function ($item) { return $item->qty; }, $request->all_items));
            $inCategory = function ($categoryId) use ($request) {
                return array_sum(array_map(function ($item) use ($categoryId) {
                    return count(array_intersect([$categoryId], $item->product->category_ids)) > 0 ? $item->qty : 0;
                }, $request->all_items));
            };
            $a = $inCategory(3) == $total;
            $b = $inCategory(3) * 2 + $inCategory(4) * 3;
            CONFIG;
        $this->parseCart($configuration)
            ->assertVariableSame('$a', false)
            ->assertVariableSame('$b', 9);
        $this->parseCart($configuration, array_slice(self::CART, 0, 2))
            ->assertVariableSame('$a', true);
    }

    /**
     * Number of distinct SKUs in the cart
     */
    public function testDistinctSkus()
    {
        $cart = self::CART;
        $cart[] = $cart[0];
        $this->parseCart(
            <<<'CONFIG'
                $a = count(array_unique(array_map(function ($item) {
                    return $item->product->sku;
                }, $request->all_items)));
                CONFIG,
            $cart
        )
            ->assertVariableSame('$a', 3);
    }

    /**
     * Custom options of the items, read through the QuoteItem wrapper
     */
    public function testCustomOptions()
    {
        $cart = self::CART;
        $cart[0]['test_options'] = [['label' => 'Test option', 'value' => 'Test A']];
        $cart[1]['test_options'] = [
            ['label' => 'Test option', 'value' => 'Test B'],
            ['label' => 'Size', 'value' => '40'],
        ];
        $cart[2]['test_options'] = [
            ['label' => 'Test option', 'value' => 'Test A'],
            ['label' => 'Size', 'value' => '12'],
        ];
        $this->parseCart(
            <<<'CONFIG'
                $countMatching = function ($value) use ($request) {
                    return array_sum(array_map(function ($item) use ($value) {
                        return isset($item->options["Test option"]) && $item->options["Test option"]["value"] == $value
                            ? $item->getQty()
                            : 0;
                    }, $request->all_items));
                };
                $a = $countMatching("Test A");
                $b = $countMatching("Test C");
                $c = max(array_map(function ($item) {
                    return $item->options["Size"]["value"] ?? 0;
                }, $request->all_items));
                $d = count(array_filter($request->all_items, function ($item) {
                    return isset($item->options["Size"]) && $item->options["Size"]["value"] >= 1;
                })) == count($request->all_items);
                CONFIG,
            $cart
        )
            ->assertVariableSame('$a', 5)
            ->assertVariableSame('$b', 0)
            ->assertVariableSame('$c', '40')
            ->assertVariableSame('$d', false);
    }

    /**
     * Attribute named by a variable (`$item->product->$attribute`) and its option label (getAttributeText)
     */
    public function testAttributeTexts()
    {
        $cart = self::CART;
        $cart[0]['product'] += ['test_class' => 11, 'texts' => ['test_class' => 'Test A']];
        $cart[1]['product'] += ['test_class' => 12, 'texts' => ['test_class' => 'Test B']];
        $this->parseCart(
            <<<'CONFIG'
                $countByText = function ($attribute, $value) use ($request) {
                    return array_sum(array_map(function ($item) use ($attribute, $value) {
                        return $item->product->$attribute && $item->product->getAttributeText($attribute) == $value
                            ? $item->qty
                            : 0;
                    }, $request->all_items));
                };
                $a = $countByText("test_class", "Test A");
                $prices = ["Test A" => 10, "Test B" => 20];
                $b = max(array_map(function ($item) use ($prices) {
                    $class = $item->product->test_class ? $item->product->getAttributeText("test_class") : "";
                    return isset($prices[$class]) ? $prices[$class] : 5;
                }, $request->all_items));
                CONFIG,
            $cart
        )
            ->assertVariableSame('$a', 2)
            ->assertVariableSame('$b', 20);
    }

    /**
     * Sums accumulated in a foreach, then used to lighten the weight of the package
     */
    public function testForeachAccumulation()
    {
        $this->parseCart(
            <<<'CONFIG'
                $catPrice = 0;
                $catWeight = 0;
                foreach ($request->all_items as $item) {
                    if (in_array(4, $item->product->category_ids)) {
                        $catPrice += $item->price * $item->qty;
                        $catWeight += $item->weight * $item->qty;
                    }
                }
                $a = $request->package_weight - ($catPrice >= 30 ? $catWeight : 0);
                CONFIG,
            self::CART,
            ['package_weight' => 8.5]
        )
            ->assertVariableSame('$catPrice', 30)
            ->assertVariableSame('$a', 4.5);
    }

    /**
     * Settings in nested arrays, found by key in a foreach or directly
     */
    public function testNestedSettings()
    {
        $this->parseCart(
            <<<'CONFIG'
                $zones = [
                    "01" => ["title" => "Test", "price" => 10],
                    "02" => ["title" => null, "price" => 20],
                ];
                foreach ($zones as $zoneId => $zone) {
                    if ($zoneId == $request->dest_region_code) {
                        $a = $zone["price"];
                        $b = isset($zone["title"]) ? $zone["title"] : "Test default";
                    }
                }
                $c = $zones[$request->dest_region_code]["price"] ?? 99;
                $d = $zones["03"]["price"] ?? 99;
                CONFIG,
            self::CART,
            ['dest_region_code' => '02']
        )
            ->assertVariableSame('$a', 20)
            ->assertVariableSame('$b', 'Test default')
            ->assertVariableSame('$c', 20)
            ->assertVariableSame('$d', 99);
    }

    /**
     * Inventory sources of the products (Product wrapper, getSourceItems)
     */
    public function testInventorySources()
    {
        $this->init();
        $this->sourceItems = [
            'TEST-1' => [['test_a', 10]],
            'TEST-2' => [['test_a', 0], ['test_b', 5]],
            'TEST-3' => [['test_a', 1]],
        ];
        $this->registerRequest(self::CART, []);
        $this->append(
            <<<'CONFIG'
                $sources = [];
                foreach ($request->all_items as $item) {
                    foreach ($item->product->getSourceItems() as $source) {
                        $sources[$source->source_code] = $source->source_code;
                    }
                }
                $a = count($sources) > 1;
                $allFrom = function ($sourceCode) use ($request) {
                    $ok = true;
                    foreach ($request->all_items as $item) {
                        foreach ($item->product->getSourceItems() as $source) {
                            if ($source->source_code != $sourceCode) {
                                $ok = false;
                            }
                        }
                    }
                    return $ok;
                };
                $b = $allFrom("test_a");
                $localCodes = ["test_a"];
                $c = count(array_filter($request->all_items, function ($item) use ($localCodes) {
                    $codes = array_filter(array_map(function ($sourceItem) use ($item) {
                        return $sourceItem->quantity >= $item->qty ? $sourceItem->source_code : null;
                    }, $item->product->getSourceItems()));
                    return count(array_intersect($localCodes, $codes)) === 0;
                }));
                CONFIG
        )
            ->assertVariableSame('$sources', ['test_a' => 'test_a', 'test_b' => 'test_b'])
            ->assertVariableSame('$a', true)
            ->assertVariableSame('$b', false)
            // TEST-2 is only in test_b, TEST-3 has 1 in test_a for 3 ordered
            ->assertVariableSame('$c', 2);
    }

    /**
     * Source items are Magento models: their getters are allowed, their resource is not
     */
    public function testInventorySourceItemGetters()
    {
        $this->init();
        $this->sourceItems = ['TEST-1' => [['test_a', 10]]];
        $this->registerRequest(array_slice(self::CART, 0, 1), []);
        $this->append(
            <<<'CONFIG'
                foreach ($request->all_items as $item) {
                    foreach ($item->product->getSourceItems() as $source) {
                        $a = $source->getSourceCode();
                        $b = $source->getQuantity();
                    }
                }
                CONFIG
        );
        $this->append(
            <<<'CONFIG'
                foreach ($request->all_items as $item) {
                    foreach ($item->product->getSourceItems() as $source) {
                        $c = $source->getResource();
                    }
                }
                CONFIG
        );
        $this->assertVariableSame('$a', 'test_a')
            ->assertVariableSame('$b', 10.0)
            ->assertVariableSame('$c', null);
    }

    /**
     * Configurable products: the child item points to its parent, whose quantity counts
     */
    public function testConfigurableChildren()
    {
        $cart = [
            [
                'item_id' => 1, 'qty' => 3, 'product_type' => 'configurable', 'sku' => 'TEST-1-A',
                'product' => ['sku' => 'TEST-1', 'test_units' => null],
            ],
            ['item_id' => 2, 'parent_item_id' => 1, 'qty' => 1, 'product' => ['sku' => 'TEST-1-A', 'test_units' => 2]],
            ['item_id' => 3, 'qty' => 2, 'product' => ['sku' => 'TEST-2', 'test_units' => 1]],
        ];
        $this->parseCart(
            <<<'CONFIG'
                $value = 0;
                foreach ($request->all_items as $child) {
                    $parent = null;
                    if ($child->parent_item_id) {
                        foreach ($request->all_items as $item) {
                            if ($item->item_id == $child->parent_item_id) {
                                $parent = $item;
                            }
                        }
                    }
                    if ($parent) {
                        $value = $value + $parent->qty * $child->product->test_units;
                    }
                }
                $b = array_sum(array_map(function ($item) {
                    return $item->parent_item_id === null ? $item->qty : 0;
                }, $request->all_items));
                $c = array_sum(array_map(function ($item) {
                    return $item->product_type == "configurable" && $item->sku == "TEST-1-A" ? $item->qty : 0;
                }, $request->all_items));
                CONFIG,
            $cart
        )
            ->assertVariableSame('$value', 6)
            ->assertVariableSame('$b', 5)
            ->assertVariableSame('$c', 3);
    }

    /**
     * Postcode without spaces, checked against a format, then against the overseas prefixes
     *
     * @param string $postcode
     * @param string|null $normalized
     * @param string $zone
     */
    #[DataProvider('postcodeNormalizationProvider')]
    public function testPostcodeNormalization(string $postcode, ?string $normalized, string $zone)
    {
        $this->parseCart(
            <<<'CONFIG'
                $postcode = implode("", explode(" ", $request->dest_postcode));
                $postcode = preg_match("/^[0-9]{5}$/", $postcode) ? $postcode : null;
                $zone = $postcode && preg_match("/^9[78]/", $postcode) ? "overseas" : "mainland";
                CONFIG,
            self::CART,
            ['dest_postcode' => $postcode]
        )
            ->assertVariableSame('$postcode', $normalized)
            ->assertVariableSame('$zone', $zone);
    }

    /**
     * @return array
     */
    public static function postcodeNormalizationProvider(): array
    {
        return [
            'plain' => ['75011', '75011', 'mainland'],
            'with a space' => ['75 011', '75011', 'mainland'],
            'overseas' => ['97400', '97400', 'overseas'],
            'invalid' => ['ABC', null, 'mainland'],
            'empty' => ['', null, 'mainland'],
        ];
    }

    /**
     * Postcode zones as regular expressions built from parts
     *
     * @param string $postcode
     * @param bool $expected
     */
    #[DataProvider('postcodeZoneProvider')]
    public function testPostcodeZoneBuiltFromParts(string $postcode, bool $expected)
    {
        $this->parseCart(
            <<<'CONFIG'
                $zone = implode("|", ["750[0-1][0-9]", "7502[0]"]);
                $a = (bool) preg_match("/^(?:" . $zone . ")/", $request->dest_postcode);
                CONFIG,
            self::CART,
            ['dest_postcode' => $postcode]
        )
            ->assertVariableSame('$a', $expected);
    }

    /**
     * @return array
     */
    public static function postcodeZoneProvider(): array
    {
        return [
            'first part' => ['75011', true],
            'second part' => ['75020', true],
            'outside' => ['75116', false],
        ];
    }

    /**
     * Alphanumeric postcodes compared as strings to ranges
     *
     * @param string $postcode
     * @param bool $inRange
     * @param bool $mainland
     */
    #[DataProvider('alphanumericPostcodeProvider')]
    public function testAlphanumericPostcodeRanges(string $postcode, bool $inRange, bool $mainland)
    {
        $this->parseCart(
            <<<'CONFIG'
                $upper = strtoupper($request->dest_postcode);
                $range = function ($min, $max) use ($upper) {
                    return $upper >= $min && $upper <= $max;
                };
                $a = $range("TE10AA", "TE59ZZ") || $range("TS10AA", "TS19ZZ");
                $b = $request->dest_country_id == "GB" && !preg_match("/^(TX|TY)/", $upper);
                CONFIG,
            self::CART,
            ['dest_postcode' => $postcode, 'dest_country_id' => 'GB']
        )
            ->assertVariableSame('$a', $inRange)
            ->assertVariableSame('$b', $mainland);
    }

    /**
     * @return array
     */
    public static function alphanumericPostcodeProvider(): array
    {
        return [
            'in the first range, lower case' => ['te12 3ab', true, true],
            'in the second range' => ['TS15 1AA', true, true],
            'between the ranges' => ['TE60 1AA', false, true],
            'excluded prefix' => ['TX1 1AA', false, false],
        ];
    }

    /**
     * Postcode compared to numbers and by its first two characters
     *
     * @param string $postcode
     * @param string $zone
     * @param bool $overseas
     */
    #[DataProvider('numericPostcodeProvider')]
    public function testNumericPostcodeComparisons(string $postcode, string $zone, bool $overseas)
    {
        $this->parseCart(
            <<<'CONFIG'
                $p = $request->dest_postcode;
                $zone = $p === "0" || $p > 0 && $p <= 2000 ? "zone1" : ($p >= 2001 && $p <= 4000 ? "zone2" : "none");
                $overseas = $request->dest_country_id == "FR" && in_array(substr($p, 0, 2), ["97", "98"]);
                CONFIG,
            self::CART,
            ['dest_postcode' => $postcode, 'dest_country_id' => 'FR']
        )
            ->assertVariableSame('$zone', $zone)
            ->assertVariableSame('$overseas', $overseas);
    }

    /**
     * @return array
     */
    public static function numericPostcodeProvider(): array
    {
        return [
            'zero' => ['0', 'zone1', false],
            'first zone' => ['1500', 'zone1', false],
            'second zone' => ['3000', 'zone2', false],
            'no zone' => ['75011', 'none', false],
            'overseas' => ['97400', 'none', true],
        ];
    }

    /**
     * List of formatted postcodes generated from a range, and the reverse: a formatted postcode as a number
     */
    public function testGeneratedPostcodes()
    {
        $configuration = <<<'CONFIG'
            $list = array_map(function ($num) {
                return substr($num, 0, 3) . " " . substr($num, 3);
            }, range("12340", "12349"));
            $a = in_array($request->dest_postcode, $list);
            $zip = preg_match("/^[0-9]{3} [0-9]{2}$/", $request->dest_postcode)
                ? (int) (substr($request->dest_postcode, 0, 3) . substr($request->dest_postcode, 4))
                : null;
            $between = function ($zip, $bounds) {
                return $zip != null && $zip >= $bounds[0] && $zip <= $bounds[1];
            };
            $b = $between($zip, [12340, 12349]);
            CONFIG;
        $this->parseCart($configuration, self::CART, ['dest_postcode' => '123 45'])
            ->assertVariableSame('$a', true)
            ->assertVariableSame('$zip', 12345)
            ->assertVariableSame('$b', true);
        $this->parseCart($configuration, self::CART, ['dest_postcode' => '12345'])
            ->assertVariableSame('$a', false)
            ->assertVariableSame('$zip', null)
            ->assertVariableSame('$b', false);
    }

    /**
     * Weekday and time of day, e.g. for a cut-off time
     *
     * @param string $time
     * @param bool $beforeCutOff
     */
    #[DataProvider('cutOffProvider')]
    public function testCutOffTime(string $time, bool $beforeCutOff)
    {
        $this->parseCart(
            '$time = strtotime("' . $time . '");
            $weekday = (int) date("w", $time);
            $minutes = (int) date("H", $time) * 60 + (int) date("i", $time);
            $a = $weekday >= 1 && $weekday <= 4 && $minutes < 17 * 60;'
        )
            ->assertVariableSame('$a', $beforeCutOff);
    }

    /**
     * @return array
     */
    public static function cutOffProvider(): array
    {
        return [
            'Thursday morning' => ['2026-11-26 09:00:00', true],
            'Thursday, one minute before' => ['2026-11-26 16:59:00', true],
            'Thursday, at the cut-off' => ['2026-11-26 17:00:00', false],
            'Sunday' => ['2026-11-29 09:00:00', false],
        ];
    }

    /**
     * Price by coupon code, with a default when the code is unknown or missing
     *
     * @param string|null $couponCode
     * @param float $expected
     */
    #[DataProvider('couponProvider')]
    public function testPriceByCouponCode(?string $couponCode, float $expected)
    {
        $this->init();
        $this->registerSource('quote', new DataObject(['coupon_code' => $couponCode]));
        $this->append('$a = ["TEST10" => 5.0, "TEST20" => 6.0][$quote->coupon_code] ?? 7.5;')
            ->assertVariableSame('$a', $expected);
    }

    /**
     * @return array
     */
    public static function couponProvider(): array
    {
        return [
            'known code' => ['TEST20', 6.0],
            'unknown code' => ['OTHER', 7.5],
        ];
    }

    /**
     * Getter on the quote (shipping address) and on the customer (custom attribute), allowed by the guard
     */
    public function testQuoteAndCustomerGetters()
    {
        $configuration = <<<'CONFIG'
            $a = !$customer->id && $quote->getShippingAddress()->vat_id ? "b2b" : "b2c";
            $b = $customer->getCustomAttribute("test_level") && $customer->getCustomAttribute("test_level")->value == 5;
            $c = $customer->id ? $customer->getCustomAttribute("test_level")->value : null;
            CONFIG;

        $address = $this->getMockBuilder(QuoteAddress::class)->disableOriginalConstructor()->onlyMethods([])
            ->getMock();
        $address->setData(['vat_id' => 'TEST123']);
        $quote = $this->getMockBuilder(QuoteModel::class)->disableOriginalConstructor()
            ->onlyMethods(['getShippingAddress'])->getMock();
        $quote->method('getShippingAddress')->willReturn($address);

        // Guest with a VAT number
        $this->init();
        $this->registerSource('quote', $quote);
        $this->registerSource('customer', null);
        $this->append($configuration)
            ->assertVariableSame('$a', 'b2b')
            ->assertVariableSame('$c', null);

        // Customer with the custom attribute
        $this->init();
        $this->registerSource('quote', $quote);
        $this->registerSource('customer', $this->newCustomer(7, ['test_level' => '5']));
        $this->append($configuration)
            ->assertVariableSame('$a', 'b2c')
            ->assertVariableSame('$b', true)
            ->assertVariableSame('$c', '5');

        // Customer without the custom attribute
        $this->init();
        $this->registerSource('quote', $quote);
        $this->registerSource('customer', $this->newCustomer(7, []));
        $this->append($configuration)
            ->assertVariableSame('$b', false);
    }

    /**
     * Free shipping threshold, free shipping flag of the request and customer group
     */
    public function testFreeShippingThreshold()
    {
        $configuration = <<<'CONFIG'
            $isFree = !$request->free_shipping && $request->package_value_with_discount >= 50
                && in_array($customer_group->id, [0, 1]);
            $price = $isFree ? 0 : 4.9;
            CONFIG;
        $cases = [
            [['package_value_with_discount' => 49.99], 1, 4.9],
            [['package_value_with_discount' => 50], 1, 0],
            [['package_value_with_discount' => 50], 2, 4.9],
            [['package_value_with_discount' => 50, 'free_shipping' => true], 0, 4.9],
        ];
        foreach ($cases as [$request, $groupId, $expected]) {
            $this->init();
            $this->registerRequest(self::CART, $request);
            $this->registerSource('customer_group', new DataObject(['id' => $groupId]));
            $this->append($configuration)
                ->assertVariableSame('$price', $expected);
        }
    }

    /**
     * A statement in error (here a method of an undefined variable) leaves the next statements working
     */
    public function testStatementInErrorDoesNotStopTheNextOnes()
    {
        $this->parseCart(
            <<<'CONFIG'
                if ($request->package_weight > 100) {
                    $fn = ["price" => 10];
                }
                $a = $fn->price;
                $b = $request->package_weight;
                CONFIG,
            self::CART,
            ['package_weight' => 2]
        )
            ->assertVariableSame('$a', null)
            ->assertVariableSame('$b', 2);
    }

    /**
     * Variables assigned in a loop or a condition stay available after it
     */
    public function testVariablesAssignedInBlocksStayAvailable()
    {
        $this->parseCart(
            <<<'CONFIG'
                foreach ($request->all_items as $item) {
                    $lastSku = $item->product->sku;
                }
                if ($request->dest_country_id == "BE") {
                    $zone = "Test";
                }
                $a = "Test " . $lastSku . " " . $zone;
                CONFIG,
            self::CART,
            ['dest_country_id' => 'BE']
        )
            ->assertVariableSame('$a', 'Test TEST-3 Test');
    }
}
