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

namespace Mageplaza\UnitPrice\Test\Unit\Model\Config\Source;

use Mageplaza\UnitPrice\Model\Config\Source\ReferenceUnit;
use PHPUnit\Framework\TestCase;

class ReferenceUnitTest extends TestCase
{
    /**
     * @return array
     */
    public static function groupProvider()
    {
        return [
            'weight' => ['weight', ['1|kg' => '1 kg', '100|g' => '100 g']],
            'volume' => ['volume', ['1|l' => '1 l', '100|ml' => '100 ml']],
            'length' => ['length', ['1|m' => '1 m']],
            'area'   => ['area', ['1|m2' => '1 m²']],
            'piece'  => ['piece', ['1|piece' => '1 piece']],
            'unknown' => ['other', []],
        ];
    }

    public function testToOptionArray()
    {
        foreach (self::groupProvider() as $name => [$group, $expected]) {
            $actual = [];
            foreach ((new ReferenceUnit($group))->toOptionArray() as $option) {
                $actual[$option['value']] = (string) $option['label'];
            }
            $this->assertSame($expected, $actual, (string) $name);
        }
    }
}
