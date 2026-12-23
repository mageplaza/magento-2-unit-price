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

namespace Mageplaza\UnitPrice\Test\Unit\Observer;

use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Mageplaza\UnitPrice\Model\Cache\ProductCleaner;
use Mageplaza\UnitPrice\Observer\CleanImportedUnitPrice;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CleanImportedUnitPriceTest extends TestCase
{
    public function testCleansOnlyRowsWithUnitData(): void
    {
        $adapter = $this->createMock(ImportProduct::class);
        $adapter->method('getNewSku')->willReturnMap([
            ['UP-1', ['entity_id' => '11']],
            ['UP-2', ['entity_id' => '12']],
        ]);
        $event = new Event(['adapter' => $adapter, 'bunch' => [
            ['sku' => 'UP-1', 'mp_unit_qty' => '500'],
            ['sku' => 'UP-2', 'price' => '4'],
        ]]);
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())->method('clean')->with(['cat_p_11']);

        (new CleanImportedUnitPrice(new ProductCleaner($cache), $this->createMock(LoggerInterface::class)))
            ->execute(new Observer(['event' => $event]));
    }
}
