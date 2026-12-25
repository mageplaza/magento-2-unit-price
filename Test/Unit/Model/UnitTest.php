<?php
/**
 * Mageplaza
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Mageplaza.com license that is
 * available through the world-wide-web at this URL:
 * https://www.mageplaza.com/LICENSE.txt
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 * @category    Mageplaza
 * @package     Mageplaza_UnitPrice
 * @copyright   Copyright (c) Mageplaza (https://www.mageplaza.com/)
 * @license     https://www.mageplaza.com/LICENSE.txt
 */

namespace Mageplaza\UnitPrice\Test\Unit\Model;

use Mageplaza\UnitPrice\Model\Unit;
use PHPUnit\Framework\TestCase;

class UnitTest extends TestCase
{
    /**
     * @var Unit
     */
    private $unit;

    protected function setUp(): void
    {
        $this->unit = new Unit();
    }

    /**
     * @return array
     */
    public static function convertProvider(): array
    {
        return [
            'g to kg'        => [500, 'g', 'kg', 0.5],
            'ml to l'        => [250, 'ml', 'l', 0.25],
            'kg to g'        => [0.333, 'kg', 'g', 333.0],
            'same unit'      => [2, 'm', 'm', 2.0],
            'm2'             => [3, 'm2', 'm2', 3.0],
            'weight/volume'  => [1, 'kg', 'l', null],
            'piece/weight'   => [1, 'piece', 'kg', null],
            'unknown source' => [1, 'xx', 'kg', null],
            'unknown target' => [1, 'kg', 'xx', null],
        ];
    }

    public function testConvert(): void
    {
        foreach (self::convertProvider() as $name => [$qty, $from, $to, $expected]) {
            $this->setUp();
            $result = $this->unit->convert($qty, $from, $to);
            if ($expected === null) {
                $this->assertNull($result, (string) $name);
            } else {
                $this->assertEqualsWithDelta($expected, $result, 1e-9, (string) $name);
            }
        }
    }

    public function testGroupAndFactor(): void
    {
        $this->assertSame('weight', $this->unit->getGroup('g'));
        $this->assertSame('area', $this->unit->getGroup('m2'));
        $this->assertNull($this->unit->getGroup('xx'));
        $this->assertSame(0.001, $this->unit->getFactor('ml'));
        $this->assertNull($this->unit->getFactor('xx'));
    }

    public function testCodeByOptionId(): void
    {
        $this->assertSame('g', $this->unit->getCodeByOptionId(1));
        $this->assertSame('piece', $this->unit->getCodeByOptionId('7'));
        $this->assertNull($this->unit->getCodeByOptionId(8));
        $this->assertNull($this->unit->getCodeByOptionId(null));
    }

    public function testLabel(): void
    {
        $this->assertSame('m²', $this->unit->getLabel('m2'));
        $this->assertSame('kg', $this->unit->getLabel('kg'));
    }

    public function testSmallestCode(): void
    {
        $this->assertSame('g', $this->unit->getSmallestCode('weight'));
        $this->assertSame('ml', $this->unit->getSmallestCode('volume'));
        $this->assertSame('m', $this->unit->getSmallestCode('length'));
        $this->assertNull($this->unit->getSmallestCode('nope'));
    }
}
