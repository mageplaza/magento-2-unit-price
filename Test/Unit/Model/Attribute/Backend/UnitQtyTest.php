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

namespace Mageplaza\UnitPrice\Test\Unit\Model\Attribute\Backend;

use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Mageplaza\UnitPrice\Model\Attribute\Backend\UnitQty;
use PHPUnit\Framework\TestCase;

class UnitQtyTest extends TestCase
{
    /**
     * @param mixed $qty
     * @param mixed $type
     *
     * @return bool
     */
    private function validate($qty, $type)
    {
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getAttributeCode')->willReturn('mp_unit_qty');
        $backend = new UnitQty();
        $backend->setAttribute($attribute);

        return $backend->validate(new DataObject(['mp_unit_qty' => $qty, 'mp_unit_type' => $type]));
    }

    /**
     * @return array
     */
    public static function validProvider()
    {
        return [
            'both empty'     => [null, null],
            'both blank'     => ['', ''],
            'integer'        => ['500', 1],
            'float'          => [0.5, '2'],
            'four decimals'  => ['0.1234', 4],
            'padded zeros'   => ['1.50000', 4],
            'max'            => ['999999.9999', 1],
        ];
    }

    public function testValid()
    {
        foreach (self::validProvider() as $name => [$qty, $type]) {
            $this->assertTrue($this->validate($qty, $type), (string) $name);
        }
    }

    /**
     * @return array
     */
    public static function invalidProvider()
    {
        return [
            'text'            => ['abc', 1],
            'zero'            => ['0', 1],
            'negative'        => ['-5', 1],
            'too large'       => ['1000000', 1],
            'five decimals'   => ['0.12345', 1],
            'qty only'        => ['500', null],
            'type only'       => [null, 1],
            'blank qty type'  => ['', 2],
        ];
    }

    public function testInvalid()
    {
        foreach (self::invalidProvider() as $name => [$qty, $type]) {
            try {
                $this->validate($qty, $type);
            } catch (LocalizedException $e) {
                $this->addToAssertionCount(1);
                continue;
            }
            $this->fail('Exception expected: ' . $name);
        }
    }

    /**
     * @return array
     */
    public static function badNumberProvider()
    {
        return [
            'exponent'      => ['1e3', 1],
            'comma'         => ['1,5', 1],
            'space only'    => [' ', 1],
            'plus sign'     => ['+5', 1],
            'hex'           => ['0' . 'xFF', 1],
            'trailing dot'  => ['5.', 1],
            'leading dot'   => ['.5', 1],
        ];
    }

    public function testBadNumberFormat()
    {
        foreach (self::badNumberProvider() as $name => [$qty, $type]) {
            try {
                $this->validate($qty, $type);
            } catch (LocalizedException $e) {
                $this->addToAssertionCount(1);
                continue;
            }
            $this->fail('Exception expected: ' . $name);
        }
    }

    public function testBadNumberMessage()
    {
        try {
            $this->validate('1e3', 1);
            $this->fail('exception expected');
        } catch (LocalizedException $e) {
            $this->assertSame('Net Content must be a number greater than 0.', (string) $e->getMessage());
        }
    }

    /**
     * @return array
     */
    public static function badTypeProvider()
    {
        return [
            'out of range' => [99],
            'zero'         => [0],
            'text'         => ['abc'],
            'negative'     => ['-1'],
        ];
    }

    public function testInvalidUnitOfMeasure()
    {
        foreach (self::badTypeProvider() as $name => [$type]) {
            try {
                $this->validate('500', $type);
            } catch (LocalizedException $e) {
                $this->assertSame('Unit of Measure is not valid.', (string) $e->getMessage(), (string) $name);
                continue;
            }
            $this->fail('Exception expected: ' . $name);
        }
    }
}
