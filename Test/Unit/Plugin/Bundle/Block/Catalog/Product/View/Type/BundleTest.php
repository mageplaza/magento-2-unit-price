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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Bundle\Block\Catalog\Product\View\Type;

use Magento\Bundle\Block\Catalog\Product\View\Type\Bundle as Subject;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\DataObject;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\ReferenceUnitResolver;
use Mageplaza\UnitPrice\Model\Unit;
use Mageplaza\UnitPrice\Plugin\Bundle\Block\Catalog\Product\View\Type\Bundle;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class BundleTest extends TestCase
{
    /**
     * @var Data|MockObject
     */
    private $helper;

    /**
     * @var ReferenceUnitResolver|MockObject
     */
    private $resolver;

    /**
     * @var TaxConfig|MockObject
     */
    private $taxConfig;

    /**
     * @var ProductResource|MockObject
     */
    private $productResource;

    /**
     * @var Subject|MockObject
     */
    private $subject;

    /**
     * @var Bundle
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->helper = $this->createMock(Data::class);
        $this->helper->method('isEnabled')->willReturn(true);
        $this->resolver = $this->createMock(ReferenceUnitResolver::class);
        $this->resolver->method('resolve')->willReturn(['qty' => 1.0, 'code' => 'kg']);
        $this->taxConfig = $this->createMock(TaxConfig::class);
        $this->taxConfig->method('getPriceDisplayType')->willReturn(TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX);
        $this->productResource = $this->createMock(ProductResource::class);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $this->subject = $this->createMock(Subject::class);
        $this->subject->method('getProduct')->willReturn(new DataObject(['id' => 10]));

        $this->plugin = new Bundle(
            $this->helper,
            new Unit(),
            $this->resolver,
            $this->taxConfig,
            $this->productResource,
            new Json(),
            $storeManager,
            $this->createMock(LoggerInterface::class)
        );
    }

    private function selection(int $id, array $data, bool $default = false, string $type = 'simple'): DataObject
    {
        return new DataObject(
            ['id' => $id + 2000, 'selection_id' => $id, 'type_id' => $type, 'is_default' => $default] + $data
        );
    }

    private function option(int $id, bool $required, array $selections): DataObject
    {
        return new DataObject(['id' => $id, 'required' => $required, 'selections' => $selections]);
    }

    public function testBuildsFactorsPerSelection(): void
    {
        $this->subject->method('getOptions')->willReturn([
            $this->option(1, true, [
                $this->selection(5, ['mp_unit_qty' => 250, 'mp_unit_type' => 1], true),
                $this->selection(6, ['mp_unit_qty' => 2, 'mp_unit_type' => 2]),
            ]),
            $this->option(2, false, [
                $this->selection(7, ['mp_unit_qty' => 100, 'mp_unit_type' => 1]),
            ]),
        ]);

        $out = json_decode($this->plugin->afterGetJsonConfig($this->subject, '{"bundleId":"3"}'), true);

        $this->assertSame('3', $out['bundleId']);
        $data = $out['mpUnitPrice'];
        $this->assertSame('1', $data['refQty']);
        $this->assertSame('kg', $data['refUnitLabel']);
        $this->assertSame('weight', $data['group']);
        $this->assertSame('excl', $data['taxMode']);
        $this->assertSame('%1 / %2 %3', $data['pattern']);
        $this->assertSame('%1 / %2 %3 (Excl. Tax: %4)', $data['patternBoth']);
        $this->assertSame([1], $data['required']);
        $this->assertEqualsWithDelta(0.25, $data['selections']['5'], 1e-9);
        $this->assertEqualsWithDelta(2.0, $data['selections']['6'], 1e-9);
        $this->assertEqualsWithDelta(0.1, $data['selections']['7'], 1e-9);
    }

    public function testReferenceQtyOtherThanOne(): void
    {
        $resolver = $this->createMock(ReferenceUnitResolver::class);
        $resolver->method('resolve')->with('weight', 1)->willReturn(['qty' => 100.0, 'code' => 'g']);
        $plugin = $this->build($resolver);
        $this->subject->method('getOptions')->willReturn([
            $this->option(1, true, [$this->selection(5, ['mp_unit_qty' => 250, 'mp_unit_type' => 1], true)]),
        ]);

        $data = json_decode($plugin->afterGetJsonConfig($this->subject, '{}'), true)['mpUnitPrice'];

        $this->assertSame('100', $data['refQty']);
        $this->assertSame('g', $data['refUnitLabel']);
        $this->assertEqualsWithDelta(2.5, $data['selections']['5'], 1e-9);
    }

    public function testNullFactorForNonSimpleDisabledMissingAndOtherGroup(): void
    {
        $this->subject->method('getOptions')->willReturn([
            $this->option(1, true, [
                $this->selection(5, ['mp_unit_qty' => 250, 'mp_unit_type' => 1], true),
                $this->selection(6, ['mp_unit_qty' => 1, 'mp_unit_type' => 2], false, 'virtual'),
                $this->selection(7, ['mp_unit_qty' => 1, 'mp_unit_type' => 2, 'mp_unit_enabled' => 0]),
                $this->selection(8, ['mp_unit_qty' => null, 'mp_unit_type' => null]),
                $this->selection(9, ['mp_unit_qty' => 500, 'mp_unit_type' => 3]),
                $this->selection(10, ['mp_unit_qty' => 1, 'mp_unit_type' => 2, 'mp_unit_enabled' => null]),
            ]),
        ]);

        $sel = json_decode($this->plugin->afterGetJsonConfig($this->subject, '{}'), true)['mpUnitPrice']['selections'];

        $this->assertEqualsWithDelta(0.25, $sel['5'], 1e-9);
        $this->assertNull($sel['6']);
        $this->assertNull($sel['7']);
        $this->assertNull($sel['8']);
        $this->assertNull($sel['9']);
        $this->assertEqualsWithDelta(1.0, $sel['10'], 1e-9);
    }

    public function testRawValuesLoadedWhenMissing(): void
    {
        $this->productResource->expects($this->once())->method('getAttributeRawValue')
            ->willReturn(['mp_unit_qty' => '500.0000', 'mp_unit_type' => '1', 'mp_unit_enabled' => null]);
        $this->subject->method('getOptions')->willReturn([
            $this->option(1, true, [$this->selection(5, [], true)]),
        ]);

        $sel = json_decode($this->plugin->afterGetJsonConfig($this->subject, '{}'), true)['mpUnitPrice']['selections'];

        $this->assertEqualsWithDelta(0.5, $sel['5'], 1e-9);
    }

    public function testDefaultSelectionGroupWins(): void
    {
        $resolver = $this->createMock(ReferenceUnitResolver::class);
        $resolver->expects($this->once())->method('resolve')->with('volume', 1)
            ->willReturn(['qty' => 1.0, 'code' => 'l']);
        $plugin = $this->build($resolver);
        $this->subject->method('getOptions')->willReturn([
            $this->option(1, true, [
                $this->selection(5, ['mp_unit_qty' => 100, 'mp_unit_type' => 1]),
                $this->selection(6, ['mp_unit_qty' => 500, 'mp_unit_type' => 3], true),
            ]),
        ]);

        $data = json_decode($plugin->afterGetJsonConfig($this->subject, '{}'), true)['mpUnitPrice'];

        $this->assertSame('volume', $data['group']);
        $this->assertNull($data['selections']['5']);
        $this->assertEqualsWithDelta(0.5, $data['selections']['6'], 1e-9);
    }

    public function testTaxMode(): void
    {
        foreach (self::taxModeProvider() as $name => [$type, $expected]) {
            $this->setUp();
            $tax = $this->createMock(TaxConfig::class);
            $tax->method('getPriceDisplayType')->willReturn($type);
            $plugin = $this->build($this->resolver, $tax);
            $this->subject->method('getOptions')->willReturn([
                $this->option(1, true, [$this->selection(5, ['mp_unit_qty' => 1, 'mp_unit_type' => 2], true)]),
            ]);

            $data = json_decode($plugin->afterGetJsonConfig($this->subject, '{}'), true)['mpUnitPrice'];

            $this->assertSame($expected, $data['taxMode'], (string) $name);
        }
    }

    public static function taxModeProvider(): array
    {
        return [
            'excl' => [TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX, 'excl'],
            'incl' => [TaxConfig::DISPLAY_TYPE_INCLUDING_TAX, 'incl'],
            'both' => [TaxConfig::DISPLAY_TYPE_BOTH, 'both'],
        ];
    }

    public function testNoUsableSelectionLeavesConfigUntouched(): void
    {
        $this->subject->method('getOptions')->willReturn([
            $this->option(1, true, [$this->selection(5, ['mp_unit_qty' => null, 'mp_unit_type' => null], true)]),
        ]);

        $this->assertSame('{"a":1}', $this->plugin->afterGetJsonConfig($this->subject, '{"a":1}'));
    }

    public function testModuleDisabledReturnsOriginal(): void
    {
        $helper = $this->createMock(Data::class);
        $helper->method('isEnabled')->willReturn(false);
        $plugin = $this->build($this->resolver, null, $helper);

        $this->assertSame('{"a":1}', $plugin->afterGetJsonConfig($this->subject, '{"a":1}'));
    }

    public function testInvalidJsonReturnsOriginal(): void
    {
        $this->assertSame('oops', $this->plugin->afterGetJsonConfig($this->subject, 'oops'));
    }

    public function testExceptionReturnsOriginal(): void
    {
        $this->subject->method('getOptions')->willThrowException(new \RuntimeException('boom'));

        $this->assertSame('{"a":1}', $this->plugin->afterGetJsonConfig($this->subject, '{"a":1}'));
    }

    private function build(
        ReferenceUnitResolver $resolver,
        ?TaxConfig $tax = null,
        ?Data $helper = null
    ): Bundle {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Bundle(
            $helper ?? $this->helper,
            new Unit(),
            $resolver,
            $tax ?? $this->taxConfig,
            $this->productResource,
            new Json(),
            $storeManager,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testSecondCallReusesCachedData(): void
    {
        $this->subject->expects($this->once())->method('getOptions')->willReturn([]);
        $this->plugin->afterGetJsonConfig($this->subject, '{"bundleId":10}');
        $this->plugin->afterGetJsonConfig($this->subject, '{"bundleId":10}');
    }
}
