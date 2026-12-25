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

use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\ReferenceUnitResolver;
use Mageplaza\UnitPrice\Model\Unit;
use PHPUnit\Framework\TestCase;

class ReferenceUnitResolverTest extends TestCase
{
    /**
     * @return array
     */
    public static function provider(): array
    {
        return [
            'default weight when empty' => ['weight', '', 1.0, 'kg'],
            'default volume'            => ['volume', '', 1.0, 'l'],
            'default length'            => ['length', '', 1.0, 'm'],
            'default area'              => ['area', '', 1.0, 'm2'],
            'default piece'             => ['piece', '', 1.0, 'piece'],
            '100 g'                     => ['weight', '100|g', 100.0, 'g'],
            '1 kg'                      => ['weight', '1|kg', 1.0, 'kg'],
            '100 ml'                    => ['volume', '100|ml', 100.0, 'ml'],
            'wrong group code'          => ['weight', '1|l', 1.0, 'kg'],
            'unknown code'              => ['weight', '1|xx', 1.0, 'kg'],
            'zero qty'                  => ['weight', '0|kg', 1.0, 'kg'],
            'negative qty'              => ['weight', '-5|g', 1.0, 'kg'],
            'not numeric'               => ['weight', 'a|kg', 1.0, 'kg'],
            'no separator'              => ['weight', '100g', 1.0, 'kg'],
            'too many parts'            => ['weight', '1|kg|x', 1.0, 'kg'],
        ];
    }

    public function testResolve(): void
    {
        foreach (self::provider() as $name => [$group, $raw, $qty, $code]) {
            $helper = $this->createMock(Data::class);
            $helper->method('getReferenceOverride')->willReturn($raw);
            $resolver = new ReferenceUnitResolver($helper, new Unit());

            $this->assertSame(['qty' => $qty, 'code' => $code], $resolver->resolve($group, 1), (string) $name);
        }
    }

    public function testGroupsAndStoresAreIndependentAndMemoized(): void
    {
        $helper = $this->createMock(Data::class);
        $helper->expects($this->exactly(3))->method('getReferenceOverride')->willReturnCallback(
            function ($group, $store) {
                return $group === 'weight' ? ($store === 2 ? '100|g' : '1|kg') : '';
            }
        );
        $resolver = new ReferenceUnitResolver($helper, new Unit());

        $this->assertSame(['qty' => 1.0, 'code' => 'kg'], $resolver->resolve('weight', 1));
        $this->assertSame(['qty' => 100.0, 'code' => 'g'], $resolver->resolve('weight', 2));
        $this->assertSame(['qty' => 1.0, 'code' => 'l'], $resolver->resolve('volume', 2));
        // memo: no further config reads
        $resolver->resolve('weight', 1);
        $resolver->resolve('weight', 2);
        $resolver->resolve('volume', 2);
    }

    public function testValueNotOfferedByTheFieldFallsBackToDefault(): void
    {
        $helper = $this->createMock(\Mageplaza\UnitPrice\Helper\Data::class);
        $helper->method('getReferenceOverride')->willReturn('250|g');
        $resolver = new \Mageplaza\UnitPrice\Model\ReferenceUnitResolver($helper, new \Mageplaza\UnitPrice\Model\Unit());
        $this->assertSame(['qty' => 1.0, 'code' => 'kg'], $resolver->resolve('weight', 4));
    }
}
