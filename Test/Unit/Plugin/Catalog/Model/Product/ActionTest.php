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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Catalog\Model\Product;

use Magento\Catalog\Model\Product\Action as Subject;
use Mageplaza\UnitPrice\Model\Cache\ProductCleaner;
use Mageplaza\UnitPrice\Plugin\Catalog\Model\Product\Action;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ActionTest extends TestCase
{
    public function testUnitAttributesCleanCache(): void
    {
        $cleaner = $this->createMock(ProductCleaner::class);
        $cleaner->method('hasUnitData')->willReturn(true);
        $cleaner->expects($this->once())->method('clean')->with([4, 5]);
        $subject = $this->createMock(Subject::class);

        $plugin = new Action($cleaner, $this->createMock(LoggerInterface::class));

        $this->assertSame($subject, $plugin->afterUpdateAttributes($subject, $subject, [4, 5], ['mp_unit_qty' => 1], 0));
    }

    public function testOtherAttributesDoNothing(): void
    {
        $cleaner = $this->createMock(ProductCleaner::class);
        $cleaner->method('hasUnitData')->willReturn(false);
        $cleaner->expects($this->never())->method('clean');
        $subject = $this->createMock(Subject::class);

        (new Action($cleaner, $this->createMock(LoggerInterface::class)))
            ->afterUpdateAttributes($subject, $subject, [4], ['price' => 1], 0);
    }
}
