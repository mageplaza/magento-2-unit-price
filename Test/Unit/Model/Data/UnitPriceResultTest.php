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

namespace Mageplaza\UnitPrice\Test\Unit\Model\Data;

use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use PHPUnit\Framework\TestCase;

class UnitPriceResultTest extends TestCase
{
    /**
     * @var array
     */
    private static $valid = ['v' => '8.00', 'x' => null, 't' => 'incl', 'q' => '1', 'u' => 'kg', 'c' => 'EUR'];

    public function testRoundTrip(): void
    {
        $result = UnitPriceResult::fromSnapshot(self::$valid);
        $this->assertNotNull($result);
        $this->assertSame(self::$valid, $result->toSnapshot());
    }

    public function testStdClassAccepted(): void
    {
        $this->assertNotNull(UnitPriceResult::fromSnapshot((object) self::$valid));
    }

    /**
     * @return array
     */
    public static function invalidProvider(): array
    {
        return [
            'unknown unit'      => [['u' => 'lightyear']],
            'unit option id'    => [['u' => '1']],
            'unit upper case'   => [['u' => 'KG']],
            'currency lower'    => [['c' => 'eur']],
            'currency 2 chars'  => [['c' => 'EU']],
            'currency 4 chars'  => [['c' => 'EURO']],
            'currency markup'   => [['c' => '<b>']],
            'currency digits'   => [['c' => 'E1R']],
            'bad tax mode'      => [['t' => 'net']],
            'value not numeric' => [['v' => 'abc']],
        ];
    }

    public function testInvalidSnapshotIsNull(): void
    {
        foreach (self::invalidProvider() as $name => [$override]) {
            $this->assertNull(UnitPriceResult::fromSnapshot($override + self::$valid), (string) $name);
        }
    }

    public function testNotAnArrayIsNull(): void
    {
        $this->assertNull(UnitPriceResult::fromSnapshot('x'));
    }
}
