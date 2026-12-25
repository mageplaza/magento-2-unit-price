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

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Directory\Model\Currency;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Pricing\PriceInfo\Base as PriceInfo;
use Magento\Tax\Model\Config as TaxConfig;
use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\ChildResolver;
use Mageplaza\UnitPrice\Model\ReferenceUnitResolver;
use Mageplaza\UnitPrice\Model\Unit;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CalculatorTest extends TestCase
{
    /**
     * @var ProductResource|null
     */
    private $productResource = null;

    /**
     * @var Data|MockObject
     */
    private $helper;

    /**
     * @var TaxConfig|MockObject
     */
    private $taxConfig;

    /**
     * @var ChildResolver|MockObject
     */
    private $childResolver;

    /**
     * @var array
     */
    private $refs = [];

    /**
     * @var float
     */
    private $rate = 1.0;

    /**
     * @var string
     */
    private $currencyCode = 'EUR';

    /**
     * @var bool
     */
    private $priceIncludesTax = false;

    /**
     * @var float
     */
    private $taxFactor = 1.2;

    /**
     * @var Calculator
     */
    private $calculator;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(Data::class);
        $this->helper->method('isEnabled')->willReturn(true);
        $this->helper->method('getReferenceOverride')->willReturnCallback(function ($group, $store) {
            return $this->refs[$store][$group] ?? '';
        });
        $this->taxConfig = $this->createStub(TaxConfig::class);
        $this->taxConfig->method('getPriceDisplayType')->willReturn(TaxConfig::DISPLAY_TYPE_INCLUDING_TAX);
        $this->taxConfig->method('displayCartPricesInclTax')->willReturn(true);
        $this->taxConfig->method('priceIncludesTax')->willReturnCallback(function () {
            return $this->priceIncludesTax;
        });
        $this->childResolver = $this->createMock(ChildResolver::class);
        $this->calculator = $this->makeCalculator($this->helper);
    }

    /**
     * @param Data $helper
     * @return Calculator
     */
    private function makeCalculator($helper)
    {
        $unit = new Unit();
        $currency = $this->createStub(Currency::class);
        $currency->method('getCurrencyCode')->willReturnCallback(function () {
            return $this->currencyCode;
        });
        $priceCurrency = $this->createStub(PriceCurrencyInterface::class);
        $priceCurrency->method('convert')->willReturnCallback(function ($amount) {
            return $amount * $this->rate;
        });
        $priceCurrency->method('round')->willReturnCallback(function ($amount) {
            return round($amount, 2);
        });
        $priceCurrency->method('getCurrency')->willReturn($currency);

        return new Calculator(
            $helper,
            $unit,
            new ReferenceUnitResolver($helper, $unit),
            $this->childResolver,
            $priceCurrency,
            $this->taxConfig,
            $this->catalogHelper(),
            $this->productResource ?? $this->createStub(ProductResource::class)
        );
    }

    /**
     * @return CatalogHelper
     */
    private function catalogHelper()
    {
        $helper = $this->createStub(CatalogHelper::class);
        $helper->method('getTaxPrice')->willReturnCallback(function ($product, $price, $incl) {
            return $incl ? round($price * $this->taxFactor, 2) : $price;
        });

        return $helper;
    }

    /**
     * @param float $incl
     * @param float $excl
     * @return PriceInfo
     */
    private function priceInfo($incl, $excl)
    {
        $amount = $this->createStub(AmountInterface::class);
        $amount->method('getValue')->willReturn($incl);
        $amount->method('getBaseAmount')->willReturn($excl);
        $price = $this->createStub(PriceInterface::class);
        $price->method('getAmount')->willReturn($amount);
        $info = $this->createStub(PriceInfo::class);
        $info->method('getPrice')->willReturn($price);

        return $info;
    }

    /**
     * @param string $type
     * @param array $data
     * @param float $incl
     * @param float $excl
     * @return FakeProduct
     */
    private function product($type, array $data, $incl = 4.0, $excl = 4.0)
    {
        $product = new FakeProduct(['type_id' => $type, 'id' => 5] + $data);
        $product->priceInfo = $this->priceInfo($incl, $excl);

        return $product;
    }

    /**
     * @return array
     */
    private function g500()
    {
        return ['mp_unit_qty' => '500', 'mp_unit_type' => '1', 'mp_unit_enabled' => '1'];
    }

    public function testCalculate500gFourEuro(): void
    {
        $r = $this->calculator->calculate(4.0, 4.0, 500, 'g', 1);
        $this->assertSame(8.0, $r->getValue());
        $this->assertNull($r->getValueExclTax());
        $this->assertSame('incl', $r->getTaxMode());
        $this->assertSame(1.0, $r->getRefQty());
        $this->assertSame('kg', $r->getRefUnit());
        $this->assertSame('EUR', $r->getCurrencyCode());
    }

    public function testCalculateStoreReferenceHundredGrams(): void
    {
        $this->refs[2]['weight'] = '100|g';
        $this->currencyCode = 'GBP';
        $r = $this->calculator->calculate(3.5, 3.5, 500, 'g', 2);
        $this->assertSame(0.7, $r->getValue());
        $this->assertSame(100.0, $r->getRefQty());
        $this->assertSame('g', $r->getRefUnit());
        $this->assertSame('GBP', $r->getCurrencyCode());
    }

    public function testCalculateStoreOverrideOneKilo(): void
    {
        $this->refs[2]['weight'] = '1|kg';
        $this->assertSame(7.0, $this->calculator->calculate(3.5, 3.5, 500, 'g', 2)->getValue());
    }

    public function testCalculateRoundsOnce(): void
    {
        $this->assertSame(3.0, $this->calculator->calculate(1.0, 1.0, 0.333, 'kg', 1)->getValue());
    }

    public function testCalculatePieceNetOneIsNull(): void
    {
        $this->assertNull($this->calculator->calculate(3.0, 3.0, 1, 'piece', 1));
    }

    public function testCalculatePieceSix(): void
    {
        $this->assertSame(0.5, $this->calculator->calculate(3.0, 3.0, 6, 'piece', 1)->getValue());
    }

    public function testCalculateWeightNetOneIsNotNull(): void
    {
        $this->assertSame(3.0, $this->calculator->calculate(3.0, 3.0, 1, 'kg', 1)->getValue());
    }

    /**
     * @return array
     */
    public static function nullProvider(): array
    {
        return [
            'zero net'      => [4.0, 4.0, 0, 'g'],
            'negative net'  => [4.0, 4.0, -5, 'g'],
            'unknown code'  => [4.0, 4.0, 500, 'xx'],
            'zero price'    => [0.0, 0.0, 500, 'g'],
            'negative price' => [-1.0, -1.0, 500, 'g'],
        ];
    }

    public function testCalculateNull(): void
    {
        foreach (self::nullProvider() as $name => [$incl, $excl, $net, $code]) {
            $this->setUp();
            $this->assertNull($this->calculator->calculate($incl, $excl, $net, $code, 1), (string) $name);
        }
    }

    public function testCalculateModuleDisabled(): void
    {
        $helper = $this->createStub(Data::class);
        $helper->method('isEnabled')->willReturn(false);
        $this->assertNull($this->makeCalculator($helper)->calculate(4.0, 4.0, 500, 'g', 1));
    }

    public function testCalculateBothHasExcl(): void
    {
        $tax = $this->createStub(TaxConfig::class);
        $tax->method('getPriceDisplayType')->willReturn(TaxConfig::DISPLAY_TYPE_BOTH);
        $this->taxConfig = $tax;
        $r = $this->makeCalculator($this->helper)->calculate(4.8, 4.0, 500, 'g', 1);
        $this->assertSame('both', $r->getTaxMode());
        $this->assertSame(9.6, $r->getValue());
        $this->assertSame(8.0, $r->getValueExclTax());
    }

    public function testCalculateExclMode(): void
    {
        $tax = $this->createStub(TaxConfig::class);
        $tax->method('getPriceDisplayType')->willReturn(TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX);
        $this->taxConfig = $tax;
        $r = $this->makeCalculator($this->helper)->calculate(4.8, 4.0, 500, 'g', 1);
        $this->assertSame('excl', $r->getTaxMode());
        $this->assertSame(8.0, $r->getValue());
        $this->assertNull($r->getValueExclTax());
    }

    public function testProductSimple(): void
    {
        $r = $this->calculator->calculateForProduct($this->product('simple', $this->g500()), 1);
        $this->assertSame(8.0, $r->getValue());
    }

    public function testProductUsesInclValueWithoutExtraCurrencyConversion(): void
    {
        $this->rate = 1.5;
        $r = $this->calculator->calculateForProduct($this->product('simple', $this->g500(), 4.8, 4.0), 1);
        $this->assertSame(9.6, $r->getValue()); // 4.8 incl per 500 g
    }

    public function testProductExclMode(): void
    {
        $tax = $this->createStub(TaxConfig::class);
        $tax->method('getPriceDisplayType')->willReturn(TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX);
        $this->taxConfig = $tax;
        $calc = $this->makeCalculator($this->helper);
        $this->assertSame(8.0, $calc->calculateForProduct($this->product('simple', $this->g500(), 4.8, 4.0), 1)->getValue());
    }

    /**
     * @return array
     */
    public static function blockedTypeProvider(): array
    {
        return [['virtual'], ['downloadable'], ['giftcard'], ['grouped'], ['something_else']];
    }

    public function testProductTypesWithoutUnitPrice(): void
    {
        foreach (self::blockedTypeProvider() as $name => [$type]) {
            $this->setUp();
            $this->childResolver->expects($this->never())->method('getLowestPriceChild');
            $result = $this->calculator->calculateForProduct($this->product($type, $this->g500()), 1);
            $this->assertNull($result, (string) $name);
        }
    }

    public function testBlockedTypeDoesNotTouchPriceOrConfig(): void
    {
        $helper = $this->createMock(Data::class);
        $helper->expects($this->never())->method('isEnabled');
        $product = new FakeProduct(['type_id' => 'grouped']);
        $product->priceInfo = null; // would fail if the price were read
        $this->assertNull($this->makeCalculator($helper)->calculateForProduct($product, 1));
    }

    public function testEnabledNullAndMissingAreShown(): void
    {
        $data = ['mp_unit_qty' => '500', 'mp_unit_type' => '1', 'mp_unit_enabled' => null];
        $this->assertNotNull($this->calculator->calculateForProduct($this->product('simple', $data), 1));
        unset($data['mp_unit_enabled']);
        $this->assertNotNull($this->calculator->calculateForProduct($this->product('simple', $data), 1));
    }

    public function testEnabledZeroHides(): void
    {
        foreach ([0, '0'] as $zero) {
            $data = ['mp_unit_enabled' => $zero] + $this->g500();
            $this->assertNull($this->calculator->calculateForProduct($this->product('simple', $data), 1));
        }
    }

    /**
     * @return array
     */
    public static function incompleteProvider(): array
    {
        return [
            'no qty'      => [['mp_unit_type' => '1']],
            'no type'     => [['mp_unit_qty' => '500']],
            'zero qty'    => [['mp_unit_qty' => '0', 'mp_unit_type' => '1']],
            'bad type id' => [['mp_unit_qty' => '5', 'mp_unit_type' => '9']],
            'nothing'     => [[]],
        ];
    }

    public function testProductIncompleteData(): void
    {
        foreach (self::incompleteProvider() as $name => [$data]) {
            $this->setUp();
            $this->assertNull($this->calculator->calculateForProduct($this->product('simple', $data), 1), (string) $name);
        }
    }

    public function testConfigurableUsesLowestChild(): void
    {
        $child = $this->product('simple', [], 6.0, 6.0);
        $child->setId(21);
        $this->childResolver->method('getLowestPriceChild')->willReturn($child);
        $this->childResolver->method('getChildUnitData')->with(21)
            ->willReturn(['qty' => 250.0, 'code' => 'g', 'enabled' => true]);
        $r = $this->calculator->calculateForProduct($this->product('configurable', []), 1);
        $this->assertSame(24.0, $r->getValue());
    }

    public function testConfigurableChildVirtualIsNull(): void
    {
        $child = $this->product('virtual', [], 6.0, 6.0);
        $this->childResolver->method('getLowestPriceChild')->willReturn($child);
        $this->childResolver->method('getChildUnitData')->willReturn(['qty' => 250.0, 'code' => 'g', 'enabled' => true]);
        $this->assertNull($this->calculator->calculateForProduct($this->product('configurable', []), 1));
    }

    public function testConfigurableChildDisabledIsNull(): void
    {
        $child = $this->product('simple', [], 6.0, 6.0);
        $this->childResolver->method('getLowestPriceChild')->willReturn($child);
        $this->childResolver->method('getChildUnitData')->willReturn(['qty' => 250.0, 'code' => 'g', 'enabled' => false]);
        $this->assertNull($this->calculator->calculateForProduct($this->product('configurable', []), 1));
    }

    public function testConfigurableNoChildOrNoData(): void
    {
        $this->childResolver->method('getLowestPriceChild')->willReturnOnConsecutiveCalls(null, $this->product('simple', []));
        $this->childResolver->method('getChildUnitData')->willReturn(null);
        $this->assertNull($this->calculator->calculateForProduct($this->product('configurable', []), 1));
        $this->assertNull($this->calculator->calculateForProduct($this->product('configurable', []), 1));
    }

    public function testConfigurableChildFallsBackToLoadedAttributes(): void
    {
        $child = $this->product('simple', $this->g500(), 4.0, 4.0);
        $this->childResolver->method('getLowestPriceChild')->willReturn($child);
        $this->childResolver->method('getChildUnitData')->willReturn(null);
        $this->assertSame(8.0, $this->calculator->calculateForProduct($this->product('configurable', []), 1)->getValue());
    }

    public function testBundleWithoutDefaultSelectionsIsNull(): void
    {
        $this->assertNull($this->calculator->calculateForProduct($this->product('bundle', []), 1, true));
    }

    /**
     * @param array|null $selections
     * @return Calculator
     */
    private function bundleCalculator($selections, $stubAmounts = true)
    {
        $this->childResolver = new ChildResolver(
            $this->createStub(\Magento\ConfigurableProduct\Pricing\Price\LowestPriceOptionsProviderInterface::class),
            $this->createStub(\Magento\Framework\App\ResourceConnection::class),
            $this->createStub(\Magento\Framework\EntityManager\MetadataPool::class),
            $this->createStub(\Magento\Eav\Model\Config::class),
            new Unit()
        );
        $base = $this->makeCalculator($this->helper);
        $unit = new Unit();

        return new class($this->helper, $unit, new ReferenceUnitResolver($this->helper, $unit), $this->childResolver, $this->readPriceCurrency($base), $this->taxConfig, $this->catalogHelper(), $this->createStub(ProductResource::class), $selections, $stubAmounts) extends Calculator {
            /**
             * @var array|null
             */
            private $fixed;

            /**
             * @var bool
             */
            private $stubAmounts;

            public function __construct($h, $u, $r, $c, $p, $t, $ch, $pr, $fixed, $stubAmounts)
            {
                parent::__construct($h, $u, $r, $c, $p, $t, $ch, $pr);
                $this->fixed = $fixed;
                $this->stubAmounts = $stubAmounts;
            }

            protected function getBundleSelectionAmounts($bundle, $selectionProduct, $selectionQty, $storeId)
            {
                if (!$this->stubAmounts) {
                    return parent::getBundleSelectionAmounts($bundle, $selectionProduct, $selectionQty, $storeId);
                }
                $amount = $selectionProduct->getPriceInfo()->getPrice('final_price')->getAmount();

                return [$amount->getValue() * $selectionQty, $amount->getBaseAmount() * $selectionQty];
            }

            protected function getBundleDefaultSelections($product)
            {
                return $this->fixed;
            }
        };
    }

    /**
     * @param Calculator $calculator
     * @return PriceCurrencyInterface
     */
    private function readPriceCurrency($calculator)
    {
        $prop = new \ReflectionProperty(Calculator::class, 'priceCurrency');

        return $prop->getValue($calculator);
    }

    public function testBundleDefaultSelections(): void
    {
        $a = $this->product('simple', ['mp_unit_qty' => '250', 'mp_unit_type' => '1'], 1.0, 1.0);
        $b = $this->product('simple', ['mp_unit_qty' => '0.25', 'mp_unit_type' => '2'], 1.0, 1.0);
        $calc = $this->bundleCalculator([['product' => $a, 'qty' => 1.0], ['product' => $b, 'qty' => 1.0]]);
        $r = $calc->calculateForProduct($this->product('bundle', []), 1, true);
        $this->assertSame(4.0, $r->getValue()); // 2.00 for 500 g
    }

    public function testBundleSelectionQtyMultipliesPriceAndContent(): void
    {
        $a = $this->product('simple', ['mp_unit_qty' => '250', 'mp_unit_type' => '1'], 1.0, 1.0);
        $calc = $this->bundleCalculator([['product' => $a, 'qty' => 2.0]]);
        $this->assertSame(4.0, $calc->calculateForProduct($this->product('bundle', []), 1, true)->getValue());
    }

    /**
     * @return array
     */
    public static function badBundleProvider(): array
    {
        return [
            'virtual selection'  => [['virtual', ['mp_unit_qty' => '1', 'mp_unit_type' => '2']]],
            'disabled selection' => [['simple', ['mp_unit_qty' => '1', 'mp_unit_type' => '2', 'mp_unit_enabled' => 0]]],
            'no data selection'  => [['simple', []]],
            'other group'        => [['simple', ['mp_unit_qty' => '1', 'mp_unit_type' => '4']]],
        ];
    }

    public function testBundleBadSelectionHides(): void
    {
        foreach (self::badBundleProvider() as $name => [$second]) {
            $this->setUp();
            $a = $this->product('simple', ['mp_unit_qty' => '250', 'mp_unit_type' => '1'], 1.0, 1.0);
            $b = $this->product($second[0], $second[1], 1.0, 1.0);
            $calc = $this->bundleCalculator([['product' => $a, 'qty' => 1.0], ['product' => $b, 'qty' => 1.0]]);
            $this->assertNull($calc->calculateForProduct($this->product('bundle', []), 1, true), (string) $name);
        }
    }

    public function testBundleIsNullWithoutFlagAndNeverTouchesTypeInstance(): void
    {
        $bundle = $this->product('bundle', []);
        $this->assertNull($this->calculator->calculateForProduct($bundle, 1));
        $this->assertSame(0, $bundle->typeInstanceCalls);
        $this->calculator->calculateForProduct($bundle, 1, true);
        $this->assertSame(1, $bundle->typeInstanceCalls);
    }

    /**
     * @param int $priceType
     * @param float|null $base
     * @return FakeProduct
     */
    private function bundleWithModel($priceType, $base = null)
    {
        $bundle = $this->product('bundle', ['price_type' => $priceType]);
        $model = $this->createStub(\Magento\Bundle\Model\Product\Price::class);
        $model->method('getSelectionFinalTotalPrice')->willReturnCallback(function ($b, $s, $bq, $sq) {
            return 3.0 * $sq * 0.8;
        });
        $bundle->priceModel = $model;
        if ($base !== null) {
            $amount = $this->createStub(AmountInterface::class);
            $price = $this->createStub(PriceInterface::class);
            $price->method('getValue')->willReturn($base);
            $price->method('getAmount')->willReturn($amount);
            $info = $this->createStub(PriceInfo::class);
            $info->method('getPrice')->willReturn($price);
            $bundle->priceInfo = $info;
        }

        return $bundle;
    }

    public function testBundleSelectionPricedByPriceModelAndConverted(): void
    {
        $this->rate = 2.0;
        $a = $this->product('simple', ['mp_unit_qty' => '250', 'mp_unit_type' => '1'], 1.0, 1.0);
        $calc = $this->bundleCalculator([['product' => $a, 'qty' => 2.0]], false);
        $r = $calc->calculateForProduct($this->bundleWithModel(0), 1, true);
        // 3.00 x 2 x 0.8 = 4.80 base -> 9.60 store currency excl, incl 11.52; 500 g -> per 1 kg incl 23.04
        $this->assertSame(23.04, $r->getValue());
    }

    public function testBundleFixedPriceAddsBasePrice(): void
    {
        $a = $this->product('simple', ['mp_unit_qty' => '250', 'mp_unit_type' => '1'], 1.0, 1.0);
        $calc = $this->bundleCalculator([['product' => $a, 'qty' => 2.0]], false);
        $r = $calc->calculateForProduct($this->bundleWithModel(1, 10.0), 1, true);
        // base 10.00 + 4.80 = 14.80 excl, incl 17.76; 500 g -> per 1 kg incl 35.52
        $this->assertSame(35.52, $r->getValue());
    }

    public function testProductThrowablePropagatesToBoundary(): void
    {
        $this->expectException(\Error::class);
        $this->calculator->calculateForProduct(null, 1);
    }

    /**
     * @param FakeProduct $product
     * @param array $data
     * @return DataObject
     */
    private function item($product, array $data = [])
    {
        $quote = new DataObject(['store_id' => 1, 'quote_currency_code' => 'EUR']);

        return new DataObject($data + [
            'quote' => $quote,
            'product' => $product,
            'qty' => 1,
            'price' => 4.0,
            'calculation_price' => 4.0,
            'price_incl_tax' => 4.8,
            'discount_amount' => 0.0,
        ]);
    }

    public function testQuoteItemSimpleMatchesCartPriceColumn(): void
    {
        $item = $this->item($this->product('simple', $this->g500()));
        $r = $this->calculator->calculateForQuoteItem($item);
        $this->assertSame(9.6, $r->getValue()); // incl 4.80 per 500 g
        $this->assertSame('incl', $r->getTaxMode());
    }

    public function testQuoteItemExclAndBothModes(): void
    {
        $tax = $this->createStub(TaxConfig::class);
        $tax->method('displayCartPricesInclTax')->willReturn(false);
        $tax->method('displayCartPricesExclTax')->willReturn(true);
        $this->taxConfig = $tax;
        $item = $this->item($this->product('simple', $this->g500()));
        $r = $this->makeCalculator($this->helper)->calculateForQuoteItem($item);
        $this->assertSame(8.0, $r->getValue());
        $this->assertSame('excl', $r->getTaxMode());

        $tax = $this->createStub(TaxConfig::class);
        $tax->method('displayCartPricesInclTax')->willReturn(false);
        $tax->method('displayCartPricesExclTax')->willReturn(false);
        $this->taxConfig = $tax;
        $r = $this->makeCalculator($this->helper)->calculateForQuoteItem($item);
        $this->assertSame('both', $r->getTaxMode());
        $this->assertSame(9.6, $r->getValue());
        $this->assertSame(8.0, $r->getValueExclTax());
    }

    public function testQuoteItemIgnoresDiscountAndCoupon(): void
    {
        $item = $this->item($this->product('simple', $this->g500()), ['discount_amount' => 2.0, 'row_total' => 4.0]);
        $this->assertSame(9.6, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemExclConvertsAndRoundsLinePriceWithoutCalculationPrice(): void
    {
        $tax = $this->createStub(TaxConfig::class);
        $tax->method('displayCartPricesInclTax')->willReturn(false);
        $tax->method('displayCartPricesExclTax')->willReturn(true);
        $this->taxConfig = $tax;
        $this->rate = 0.875;
        $item = $this->item($this->product('simple', $this->g500()), [
            'price' => 3.0,
            'calculation_price' => 3.0,
            'price_incl_tax' => 2.63,
            'qty' => 10,
        ]);
        $item->getQuote()->setQuoteCurrencyCode('GBP');
        $this->assertSame(5.26, $this->makeCalculator($this->helper)->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemUsesQuoteCurrency(): void
    {
        $item = $this->item($this->product('simple', $this->g500()));
        $item->getQuote()->setQuoteCurrencyCode('GBP');
        $this->assertSame('GBP', $this->calculator->calculateForQuoteItem($item)->getCurrencyCode());
    }

    public function testQuoteItemRemovesFixedOptionSurcharge(): void
    {
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '1,2', 'option_1' => 'x', 'option_2' => '7,8'];
        $product->options = [
            1 => new FakeOption(['group' => 'text', 'price' => 0.5, 'price_type' => 'fixed']),
            2 => $this->selectOption([7 => [0.3, 'fixed'], 8 => [0.2, 'fixed']]),
        ];
        // base 4.00 + 1.00 options = 5.00 excl; incl 6.00
        $item = $this->item($product, ['price' => 5.0, 'calculation_price' => 5.0, 'price_incl_tax' => 6.0]);
        $this->assertSame(9.6, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemRemovesPercentOptionSurcharge(): void
    {
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '2', 'option_2' => '7'];
        $product->options = [2 => $this->selectOption([7 => [10, 'percent']])];
        // base 4.00 + 10 percent = 4.40
        $item = $this->item($product, ['price' => 4.4, 'calculation_price' => 4.4, 'price_incl_tax' => 5.28]);
        $this->assertSame(9.6, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemSurchargeConvertedToQuoteCurrency(): void
    {
        $this->rate = 2.0;
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '1', 'option_1' => 'x'];
        $product->options = [1 => new FakeOption(['group' => 'text', 'price' => 1.0, 'price_type' => 'fixed'])];
        // base currency 4 + 1 = 5; quote currency (x2): excl 10, incl 12
        $item = $this->item($product, ['price' => 5.0, 'calculation_price' => 10.0, 'price_incl_tax' => 12.0]);
        $this->assertSame(19.2, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemIncludesTaxFixedOption(): void
    {
        $this->priceIncludesTax = true;
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '1', 'option_1' => 'x'];
        $product->options = [1 => new FakeOption(['group' => 'text', 'price' => 1.2, 'price_type' => 'fixed'])];
        // base 4.00 excl / 4.80 incl + option 1.20 incl (1.00 excl), tax 20 percent
        $item = $this->item($product, [
            'price' => 5.0, 'calculation_price' => 5.0, 'price_incl_tax' => 6.0, 'tax_percent' => 20,
        ]);
        $r = $this->calculator->calculateForQuoteItem($item);
        $this->assertSame(9.6, $r->getValue());
    }

    public function testQuoteItemIncludesTaxBothModeSplitsExcl(): void
    {
        $this->priceIncludesTax = true;
        $this->taxConfig = $this->createStub(TaxConfig::class);
        $this->taxConfig->method('displayCartPricesInclTax')->willReturn(false);
        $this->taxConfig->method('displayCartPricesExclTax')->willReturn(false);
        $this->taxConfig->method('priceIncludesTax')->willReturn(true);
        $calc = $this->makeCalculator($this->helper);
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '1', 'option_1' => 'x'];
        $product->options = [1 => new FakeOption(['group' => 'text', 'price' => 1.2, 'price_type' => 'fixed'])];
        $item = $this->item($product, [
            'price' => 5.0, 'calculation_price' => 5.0, 'price_incl_tax' => 6.0, 'tax_percent' => 20,
        ]);
        $r = $calc->calculateForQuoteItem($item);
        $this->assertSame(9.6, $r->getValue());
        $this->assertSame(8.0, $r->getValueExclTax());
    }

    public function testQuoteItemIncludesTaxPercentOption(): void
    {
        $this->priceIncludesTax = true;
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '2', 'option_2' => '7'];
        $product->options = [2 => $this->selectOption([7 => [10, 'percent']])];
        // base incl 4.80 + 10 percent = 5.28 incl, 4.40 excl
        $item = $this->item($product, [
            'price' => 4.4, 'calculation_price' => 4.4, 'price_incl_tax' => 5.28, 'tax_percent' => 20,
        ]);
        $this->assertSame(9.6, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemCustomPriceKeepsWholePrice(): void
    {
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => '1', 'option_1' => 'x'];
        $product->options = [1 => new FakeOption(['group' => 'text', 'price' => 0.5, 'price_type' => 'fixed'])];
        $item = $this->item($product, [
            'price' => 3.0, 'calculation_price' => 3.0, 'price_incl_tax' => 3.6, 'custom_price' => 3.0,
        ]);
        $this->assertSame(7.2, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemWithoutOptionsIsUnchanged(): void
    {
        $product = $this->product('simple', $this->g500());
        $product->customOptions = ['option_ids' => ''];
        $item = $this->item($product);
        $this->assertSame(9.6, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    /**
     * @param array $values
     * @return FakeOption
     */
    private function selectOption(array $values)
    {
        $option = new FakeOption(['group' => 'select']);
        $option->values = $values;

        return $option;
    }

    public function testQuoteItemConfigurableUsesChildNetAndParentPrice(): void
    {
        $parent = $this->product('configurable', []);
        $childItem = new DataObject(['product' => $this->product('simple', $this->g500())]);
        $item = $this->item($parent, ['children' => [$childItem]]);
        $this->assertSame(9.6, $this->calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemConfigurableChildVirtualOrDisabledOrMissing(): void
    {
        $parent = $this->product('configurable', []);
        $virtual = new DataObject(['product' => $this->product('virtual', $this->g500())]);
        $disabled = new DataObject(['product' => $this->product('simple', ['mp_unit_enabled' => 0] + $this->g500())]);
        $this->assertNull($this->calculator->calculateForQuoteItem($this->item($parent, ['children' => [$virtual]])));
        $this->assertNull($this->calculator->calculateForQuoteItem($this->item($parent, ['children' => [$disabled]])));
        $this->assertNull($this->calculator->calculateForQuoteItem($this->item($parent, ['children' => []])));
    }

    public function testQuoteItemBundleSumsChildContent(): void
    {
        $calculator = $this->bundleCalculator(null);
        $parent = $this->product('bundle', []);
        $parent->customOptions = ['selection_qty_31' => '2', 'selection_qty_32' => '1'];
        $c1 = new DataObject([
            'product' => $this->product('simple', ['mp_unit_qty' => '250', 'mp_unit_type' => '1']),
            'qty' => 4,
        ]);
        $c1->getProduct()->customOptions = ['selection_id' => '31'];
        $c2 = new DataObject([
            'product' => $this->product('simple', ['mp_unit_qty' => '0.5', 'mp_unit_type' => '2']),
            'qty' => 2,
        ]);
        $c2->getProduct()->customOptions = ['selection_id' => '32'];
        // per bundle: 2 x 250 g + 1 x 0.5 kg = 1 kg; bundle price 20.00 for qty 2 -> 10.00 / unit incl 12.00
        $item = $this->item($parent, [
            'children' => [$c1, $c2],
            'qty' => 2,
            'row_total' => 20.0,
            'base_row_total' => 20.0,
            'row_total_incl_tax' => 24.0,
        ]);
        $this->assertSame(12.0, $calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemBundleFallsBackToChildQtyOverParentQty(): void
    {
        $calculator = $this->bundleCalculator(null);
        $parent = $this->product('bundle', []);
        $c1 = new DataObject(['product' => $this->product('simple', $this->g500()), 'qty' => 4]);
        $item = $this->item($parent, [
            'children' => [$c1], 'qty' => 2, 'row_total' => 10.0, 'base_row_total' => 10.0, 'row_total_incl_tax' => 12.0,
        ]);
        // per bundle 2 x 500 g = 1 kg, unit price incl 6.00
        $this->assertSame(6.0, $calculator->calculateForQuoteItem($item)->getValue());
    }

    public function testQuoteItemBundleBadChildren(): void
    {
        $calculator = $this->bundleCalculator(null);
        $parent = $this->product('bundle', []);
        $base = ['qty' => 1, 'row_total' => 10.0, 'base_row_total' => 10.0, 'row_total_incl_tax' => 12.0];
        $virtual = new DataObject(['product' => $this->product('virtual', $this->g500()), 'qty' => 1]);
        $disabled = new DataObject(['product' => $this->product('simple', ['mp_unit_enabled' => 0] + $this->g500()), 'qty' => 1]);
        $nodata = new DataObject(['product' => $this->product('simple', []), 'qty' => 1]);
        $litre = new DataObject(['product' => $this->product('simple', ['mp_unit_qty' => '1', 'mp_unit_type' => '4']), 'qty' => 1]);
        $ok = new DataObject(['product' => $this->product('simple', $this->g500()), 'qty' => 1]);
        foreach ([[$virtual], [$disabled], [$nodata], [$ok, $litre], []] as $children) {
            $item = $this->item($parent, ['children' => $children] + $base);
            $this->assertNull($calculator->calculateForQuoteItem($item));
        }
    }

    public function testQuoteItemTypesAndChildRows(): void
    {
        foreach (['virtual', 'downloadable', 'giftcard', 'grouped'] as $type) {
            $this->assertNull($this->calculator->calculateForQuoteItem(
                $this->item($this->product($type, $this->g500()))
            ));
        }
        $child = $this->item($this->product('simple', $this->g500()), ['parent_item' => new DataObject()]);
        $this->assertNull($this->calculator->calculateForQuoteItem($child));
    }

    public function testQuoteItemEnabledNullShownZeroHidden(): void
    {
        $data = ['mp_unit_qty' => '500', 'mp_unit_type' => '1', 'mp_unit_enabled' => null];
        $this->assertNotNull($this->calculator->calculateForQuoteItem($this->item($this->product('simple', $data))));
        $data['mp_unit_enabled'] = 0;
        $this->assertNull($this->calculator->calculateForQuoteItem($this->item($this->product('simple', $data))));
    }

    public function testQuoteItemThrowablePropagatesToBoundary(): void
    {
        $this->expectException(\Error::class);
        $this->calculator->calculateForQuoteItem(new DataObject());
    }

    public function testMissingUnitDataIsReadFromResource(): void
    {
        $resource = $this->createMock(ProductResource::class);
        $resource->expects($this->once())->method('getAttributeRawValue')
            ->willReturn(['mp_unit_qty' => '500', 'mp_unit_type' => '1', 'mp_unit_enabled' => null]);
        $this->productResource = $resource;
        $product = $this->getMockBuilder(\Magento\Catalog\Model\Product::class)
            ->disableOriginalConstructor()->onlyMethods(['getId', 'getStoreId'])->getMock();
        $product->method('getId')->willReturn(5);
        $product->method('getStoreId')->willReturn(1);
        $method = new \ReflectionMethod(Calculator::class, 'readUnitData');
        $data = $method->invoke($this->makeCalculator($this->helper), $product);
        $this->assertSame(['qty' => 500.0, 'code' => 'g', 'enabled' => true], $data);
    }

    public function testLoadedUnitDataIsNotReadAgain(): void
    {
        $resource = $this->createMock(ProductResource::class);
        $resource->expects($this->never())->method('getAttributeRawValue');
        $this->productResource = $resource;
        $product = $this->getMockBuilder(\Magento\Catalog\Model\Product::class)
            ->disableOriginalConstructor()->onlyMethods(['getId'])->getMock();
        $product->method('getId')->willReturn(5);
        $product->setData('mp_unit_qty', null);
        $method = new \ReflectionMethod(Calculator::class, 'readUnitData');
        $this->assertNull($method->invoke($this->makeCalculator($this->helper), $product));
    }
}
