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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Catalog\Pricing\Render;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Render\FinalPriceBox as Subject;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use Mageplaza\UnitPrice\Model\Formatter;
use Mageplaza\UnitPrice\Plugin\Catalog\Pricing\Render\FinalPriceBox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FinalPriceBoxTest extends TestCase
{
    /**
     * @var Calculator|MockObject
     */
    private $calculator;

    /**
     * @var Formatter|MockObject
     */
    private $formatter;

    /**
     * @var Data|MockObject
     */
    private $helper;

    /**
     * @var FinalPriceBox
     */
    private $plugin;

    /**
     * @var CacheInterface|MockObject
     */
    private $cache;

    /**
     * @var StateInterface|MockObject
     */
    private $cacheState;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManager;

    protected function setUp(): void
    {
        $this->calculator = $this->createMock(Calculator::class);
        $this->formatter = $this->createMock(Formatter::class);
        $this->helper = $this->createMock(Data::class);
        $this->helper->method('isEnabled')->willReturn(true);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->storeManager->method('getStore')->willReturn($store);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->cacheState = $this->createMock(StateInterface::class);
        $this->plugin = $this->plugin($this->helper);
    }

    /**
     * @param Data $helper
     * @return FinalPriceBox
     */
    private function plugin($helper)
    {
        return new FinalPriceBox(
            $this->calculator,
            $this->formatter,
            $helper,
            $this->storeManager,
            $this->createMock(LoggerInterface::class),
            $this->cache,
            $this->cacheState
        );
    }

    /**
     * @param string $typeId
     * @param string|null $zone
     * @param string $priceCode
     * @param array $extra
     * @return Subject|MockObject
     */
    private function box($typeId, $zone, $priceCode = 'final_price', array $extra = [])
    {
        $product = $this->createMock(Product::class);
        $product->method('getTypeId')->willReturn($typeId);
        $product->method('getId')->willReturn(15);
        $price = $this->createMock(PriceInterface::class);
        $price->method('getPriceCode')->willReturn($priceCode);
        $data = array_merge(['zone' => $zone], $extra);
        $box = $this->createMock(Subject::class);
        $box->method('getSaleableItem')->willReturn($product);
        $box->method('getPrice')->willReturn($price);
        $box->method('getCacheKey')->willReturn('core-key');
        $box->method('getIdentities')->willReturn(['cat_p_15']);
        $box->method('getData')->willReturnCallback(function ($key) use (&$data) {
            return $data[$key] ?? null;
        });
        $box->method('hasData')->willReturnCallback(function ($key) use (&$data) {
            return array_key_exists($key, $data);
        });
        $box->method('setData')->willReturnCallback(function ($key, $value) use (&$data, $box) {
            $data[$key] = $value;

            return $box;
        });

        return $box;
    }

    public function testAppendsElementForSimpleInListing(): void
    {
        $result = $this->createMock(UnitPriceResult::class);
        $this->calculator->expects($this->once())->method('calculateForProduct')
            ->with($this->anything(), 2, false)->willReturn($result);
        $this->formatter->expects($this->once())->method('toHtml')->with($result, 15, false)->willReturn('<div/>');

        $box = $this->box('simple', 'item_list');

        $this->assertSame('<p>box</p><div/>', $this->plugin->afterToHtml($box, '<p>box</p>'));
    }

    public function testEmptyElementIsNotFlagged(): void
    {
        $this->formatter->method('toHtml')->willReturn('');

        $this->assertSame('<p>box</p>', $this->plugin->afterToHtml($this->box('simple', 'item_view'), '<p>box</p>'));
    }

    public function testEmptyResultReturnedUnchanged(): void
    {
        $this->calculator->expects($this->never())->method('calculateForProduct');

        $this->assertSame('', $this->plugin->afterToHtml($this->box('simple', 'item_view'), ''));
    }

    public function testOtherPriceCodeSkipped(): void
    {
        $this->calculator->expects($this->never())->method('calculateForProduct');

        $this->assertSame(
            'x',
            $this->plugin->afterToHtml($this->box('simple', 'item_view', 'configured_price'), 'x')
        );
    }

    public function testCloneBoxSkipped(): void
    {
        $this->calculator->expects($this->never())->method('calculateForProduct');

        $box = $this->box('simple', 'item_view', 'final_price', ['price_id_suffix' => '_clone']);

        $this->assertSame('x', $this->plugin->afterToHtml($box, 'x'));
    }

    public function testAppendedOnlyOncePerInstance(): void
    {
        $this->formatter->method('toHtml')->willReturn('<div/>');
        $box = $this->box('simple', 'item_view');

        $this->assertSame('x<div/>', $this->plugin->afterToHtml($box, 'x'));
        $this->assertSame('x', $this->plugin->afterToHtml($box, 'x'));
    }

    public function testBundleHiddenOutsideItemView(): void
    {
        $this->calculator->expects($this->never())->method('calculateForProduct');
        $this->formatter->expects($this->never())->method('toHtml');

        $this->assertSame('x', $this->plugin->afterToHtml($this->box('bundle', 'item_list'), 'x'));
    }

    public function testBundleInItemViewUsesBundleFlagAndPlaceholder(): void
    {
        $this->calculator->expects($this->once())->method('calculateForProduct')
            ->with($this->anything(), 2, true)->willReturn(null);
        $this->formatter->expects($this->once())->method('toHtml')->with(null, 15, true)->willReturn('<div></div>');

        $this->assertSame('x<div></div>', $this->plugin->afterToHtml($this->box('bundle', 'item_view'), 'x'));
    }

    public function testConfigurablePlaceholderInAnyZone(): void
    {
        $this->calculator->method('calculateForProduct')->with($this->anything(), 2, false)->willReturn(null);
        $this->formatter->expects($this->once())->method('toHtml')->with(null, 15, true)->willReturn('<div></div>');

        $box = $this->box('configurable', 'item_list');

        $this->assertSame('x<div></div>', $this->plugin->afterToHtml($box, 'x'));
    }

    public function testModuleDisabledAddsNothing(): void
    {
        $helper = $this->createMock(Data::class);
        $helper->method('isEnabled')->willReturn(false);
        $plugin = $this->plugin($helper);
        $this->cache->expects($this->never())->method('load');
        $this->formatter->expects($this->never())->method('toHtml');

        $this->assertSame('x', $plugin->afterToHtml($this->box('configurable', 'item_view'), 'x'));
    }

    public function testThrowableReturnsOriginal(): void
    {
        $this->calculator->method('calculateForProduct')->willThrowException(new \RuntimeException('boom'));

        $this->assertSame('x', $this->plugin->afterToHtml($this->box('simple', 'item_view'), 'x'));
    }

    public function testCacheMissSavesLineWithCoreTags(): void
    {
        $this->cacheState->method('isEnabled')->with('block_html')->willReturn(true);
        $this->cache->method('load')->willReturn(false);
        $this->formatter->expects($this->once())->method('toHtml')->willReturn('<div/>');
        $this->cache->expects($this->once())->method('save')
            ->with('mp:<div/>', $this->stringStartsWith('MP_UNIT_PRICE_'), ['block_html', 'cat_p_15'], 86400);

        $this->assertSame('x<div/>', $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x'));
    }

    public function testCacheHitSkipsCalculation(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $this->cache->method('load')->willReturn('mp:<div/>');
        $this->calculator->expects($this->never())->method('calculateForProduct');
        $this->cache->expects($this->never())->method('save');

        $this->assertSame('x<div/>', $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x'));
    }

    public function testCachedEmptyLineSkipsCalculation(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $this->cache->method('load')->willReturn('mp:');
        $this->calculator->expects($this->never())->method('calculateForProduct');

        $this->assertSame('x', $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x'));
    }

    public function testEmptyLineIsCachedToo(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $this->cache->method('load')->willReturn(false);
        $this->formatter->method('toHtml')->willReturn('');
        $this->cache->expects($this->once())->method('save')->with('mp:');

        $this->assertSame('x', $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x'));
    }

    public function testCacheKeyDependsOnReferenceUnits(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $keys = [];
        $this->cache->method('load')->willReturnCallback(function ($key) use (&$keys) {
            $keys[] = $key;

            return 'mp:';
        });
        $this->helper->method('getReferenceOverride')->willReturnOnConsecutiveCalls(
            '1kg', '1l', '1m', '1m2', '1pc',
            '100g', '1l', '1m', '1m2', '1pc'
        );

        $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x');
        $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x');

        $this->assertCount(2, $keys);
        $this->assertNotSame($keys[0], $keys[1]);
    }

    public function testCacheDisabledCalculatesWithoutCache(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(false);
        $this->cache->expects($this->never())->method('load');
        $this->cache->expects($this->never())->method('save');
        $this->formatter->expects($this->once())->method('toHtml')->willReturn('<div/>');

        $this->assertSame('x<div/>', $this->plugin->afterToHtml($this->box('simple', 'item_list'), 'x'));
    }

    public function testNoCacheWhenCoreBoxIsNotCached(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $this->cache->expects($this->never())->method('load');
        $this->cache->expects($this->never())->method('save');
        $this->formatter->method('toHtml')->willReturn('<div/>');

        $box = $this->box('simple', 'item_view', 'final_price', ['cache_lifetime' => false]);

        $this->assertSame('x<div/>', $this->plugin->afterToHtml($box, 'x'));
    }

    public function testBundleListingSkipsCache(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $this->cache->expects($this->never())->method('load');

        $this->assertSame('x', $this->plugin->afterToHtml($this->box('bundle', 'item_list'), 'x'));
    }

    public function testCacheTagsIncludeBoxCacheTags(): void
    {
        $this->cacheState->method('isEnabled')->willReturn(true);
        $this->cache->method('load')->willReturn(false);
        $this->formatter->method('toHtml')->willReturn('');
        $this->cache->expects($this->once())->method('save')
            ->with('mp:', $this->anything(), ['extra', 'block_html', 'cat_p_15'], 86400);

        $box = $this->box('simple', 'item_list', 'final_price', ['cache_tags' => ['extra']]);
        $this->plugin->afterToHtml($box, 'x');
    }
}
