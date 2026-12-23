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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Bundle\Block\Sales\Order\Items;

use Magento\Bundle\Block\Sales\Order\Items\Renderer as Subject;
use Magento\Sales\Model\Order\Invoice\Item as InvoiceItem;
use Magento\Sales\Model\Order\Item as OrderItem;
use Mageplaza\UnitPrice\Plugin\Bundle\Block\Sales\Order\Items\Renderer;
use Mageplaza\UnitPrice\ViewModel\UnitPrice;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RendererTest extends TestCase
{
    private const OPTION = ['label' => 'Unit Price', 'value' => '$10.83 / 1 kg'];

    /**
     * @var UnitPrice|MockObject
     */
    private $viewModel;

    /**
     * @var Renderer
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->viewModel = $this->createMock(UnitPrice::class);
        $this->viewModel->method('getOrderItemText')->willReturn('$10.83 / 1 kg');
        $this->plugin = new Renderer($this->viewModel, $this->createMock(LoggerInterface::class));
    }

    /**
     * @param string $type
     * @param OrderItem|null $parent
     * @return OrderItem|MockObject
     */
    private function orderItem($type = 'bundle', $parent = null)
    {
        $item = $this->getMockBuilder(OrderItem::class)->disableOriginalConstructor()
            ->onlyMethods(['getParentItem', 'getProductType'])->getMock();
        $item->method('getParentItem')->willReturn($parent);
        $item->method('getProductType')->willReturn($type);

        return $item;
    }

    /**
     * @param object $item
     * @return Subject|MockObject
     */
    private function renderer($item)
    {
        $subject = $this->createMock(Subject::class);
        $subject->method('getItem')->willReturn($item);

        return $subject;
    }

    public function testOrderBundleParentGetsUnitPriceOption(): void
    {
        $existing = [['label' => 'Gift', 'value' => 'x']];

        $this->assertSame(
            [$existing[0], self::OPTION],
            $this->plugin->afterGetItemOptions($this->renderer($this->orderItem()), $existing)
        );
    }

    public function testInvoiceItemUsesOrderItem(): void
    {
        $invoiceItem = $this->createMock(InvoiceItem::class);
        $invoiceItem->method('getOrderItem')->willReturn($this->orderItem());

        $this->assertSame([self::OPTION], $this->plugin->afterGetItemOptions($this->renderer($invoiceItem), []));
    }

    public function testBundleChildUnchanged(): void
    {
        $item = $this->orderItem('simple', $this->orderItem());

        $this->assertSame([], $this->plugin->afterGetItemOptions($this->renderer($item), []));
    }

    public function testNoSnapshotUnchanged(): void
    {
        $viewModel = $this->createMock(UnitPrice::class);
        $viewModel->method('getOrderItemText')->willReturn('');
        $plugin = new Renderer($viewModel, $this->createMock(LoggerInterface::class));

        $this->assertSame([], $plugin->afterGetItemOptions($this->renderer($this->orderItem()), []));
    }

    public function testThrowableReturnsOriginal(): void
    {
        $viewModel = $this->createMock(UnitPrice::class);
        $viewModel->method('getOrderItemText')->willThrowException(new \RuntimeException('boom'));
        $plugin = new Renderer($viewModel, $this->createMock(LoggerInterface::class));

        $this->assertSame(['a'], $plugin->afterGetItemOptions($this->renderer($this->orderItem()), ['a']));
    }
}
