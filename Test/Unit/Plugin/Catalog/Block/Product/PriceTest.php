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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Catalog\Block\Product;

use Magento\Catalog\Block\Product\Price as Subject;
use Magento\Catalog\Model\Product;
use Mageplaza\UnitPrice\Plugin\Catalog\Block\Product\Price;
use Mageplaza\UnitPrice\ViewModel\UnitPrice;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PriceTest extends TestCase
{
    /**
     * @var UnitPrice|MockObject
     */
    private $viewModel;

    /**
     * @var Price
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->viewModel = $this->createMock(UnitPrice::class);
        $this->plugin = new Price($this->viewModel, $this->createMock(LoggerInterface::class));
    }

    /**
     * @param string $name
     * @return Subject|MockObject
     */
    private function block($name)
    {
        $block = $this->createMock(Subject::class);
        $block->method('getNameInLayout')->willReturn($name);
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(7);
        $block->method('getProduct')->willReturn($product);
        $block->method('getChildHtml')->with('mp_unit_price.configurable')->willReturn('<conf/>');

        return $block;
    }

    public function testAppendsAfterAnyTemplateOfProductInfoPrice(): void
    {
        $this->viewModel->method('getProductHtml')->willReturn('<simple/>');

        $this->assertSame(
            '<po-price/><simple/><conf/>',
            $this->plugin->afterToHtml($this->block('product.info.price'), '<po-price/>')
        );
    }

    public function testOtherBlockUnchanged(): void
    {
        $this->viewModel->expects($this->never())->method('getProductHtml');

        $this->assertSame('x', $this->plugin->afterToHtml($this->block('product.price.final'), 'x'));
    }

    public function testEmptyPriceBlockGetsNoUnitPrice(): void
    {
        $this->viewModel->expects($this->never())->method('getProductHtml');

        $this->assertSame('', $this->plugin->afterToHtml($this->block('product.info.price'), ''));
    }

    public function testThrowableReturnsOriginal(): void
    {
        $this->viewModel->method('getProductHtml')->willThrowException(new \RuntimeException('boom'));

        $this->assertSame('x', $this->plugin->afterToHtml($this->block('product.info.price'), 'x'));
    }

    public function testSkippedWhenTemplateAlreadyRendersUnitPrice(): void
    {
        $this->viewModel->expects($this->never())->method('getProductHtml');
        $html = '<div class="mp-unit-price" data-role="mp-unit-price" data-product-id="7">x</div>';

        $this->assertSame($html, $this->plugin->afterToHtml($this->block('product.info.price'), $html));
    }
}
