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

namespace Mageplaza\UnitPrice\Test\Unit\Model\Cache;

use Magento\Framework\App\CacheInterface;
use Mageplaza\UnitPrice\Model\Cache\ProductCleaner;
use PHPUnit\Framework\TestCase;

class ProductCleanerTest extends TestCase
{
    public function testHasUnitData(): void
    {
        $cleaner = new ProductCleaner($this->createMock(CacheInterface::class));

        $this->assertTrue($cleaner->hasUnitData(['mp_unit_qty' => '500']));
        $this->assertTrue($cleaner->hasUnitData(['mp_unit_enabled' => null]));
        $this->assertFalse($cleaner->hasUnitData(['price' => '5']));
    }

    public function testCleansProductTags(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())->method('clean')->with(['cat_p_3', 'cat_p_9']);

        (new ProductCleaner($cache))->clean(['3', 9, 3, 0]);
    }

    public function testNothingToClean(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->never())->method('clean');

        (new ProductCleaner($cache))->clean([]);
    }
}
