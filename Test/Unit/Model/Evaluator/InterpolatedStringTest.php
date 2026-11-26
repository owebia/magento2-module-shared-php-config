<?php

/**
 * Copyright © Owebia. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Owebia\SharedPhpConfig\Test\Unit\Model\Evaluator;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Strings with variables ("… $var …"), evaluated as PHP does: they were refused (« Unsupported expression »), which
 * removed the method, or the whole carrier
 */
#[AllowMockObjectsWithoutExpectations]
class InterpolatedStringTest extends AbstractTestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function stringProvider(): array
    {
        return [
            'variable' => ['$a = 5; $s = "price: $a EUR";', 'price: 5 EUR'],
            'braces' => ['$a = 5; $s = "{$a}0";', '50'],
            'array key' => ['$a = ["k" => 3]; $s = "value {$a[\'k\']}";', 'value 3'],
            'array key, simple syntax' => ['$a = ["k" => 3]; $s = "value $a[k]";', 'value 3'],
            'property' => ['$o = (object)["sku" => "SBX-003"]; $s = "sku {$o->sku}";', 'sku SBX-003'],
            'float' => ['$a = 1.5; $s = "$a kg";', '1.5 kg'],
            'null' => ['$a = null; $s = "[$a]";', '[]'],
            'true' => ['$a = true; $s = "[$a]";', '[1]'],
            'false' => ['$a = false; $s = "[$a]";', '[]'],
            'several' => ['$a = 1; $b = 2; $s = "$a + $b = " . ($a + $b);', '1 + 2 = 3'],
            'escaped dollar' => ['$s = "\\$a";', '$a'],
        ];
    }

    #[DataProvider('stringProvider')]
    public function testInterpolatedString(string $configuration, string $expected): void
    {
        $this->parse($configuration)
            ->assertVariableSame('$s', $expected);
    }

    /**
     * PHP would give « Array » with a warning: refused, the statement is skipped
     */
    public function testArrayRefused(): void
    {
        $this->parse('$s = "before"; $a = [1]; $s = "value $a";')
            ->assertVariableSame('$s', 'before');
    }
}
