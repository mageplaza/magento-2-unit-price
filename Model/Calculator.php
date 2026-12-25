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

namespace Mageplaza\UnitPrice\Model;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;

class Calculator
{
    private const TYPE_SIMPLE = 'simple';
    private const TYPE_CONFIGURABLE = 'configurable';
    private const TYPE_BUNDLE = 'bundle';
    private const FINAL_PRICE = 'final_price';
    private const BASE_PRICE = 'base_price';
    private const PRICE_TYPE_FIXED = 1;

    /**
     * @param Data $helper
     * @param Unit $unit
     * @param ReferenceUnitResolver $referenceResolver
     * @param ChildResolver $childResolver
     * @param PriceCurrencyInterface $priceCurrency
     * @param TaxConfig $taxConfig
     * @param CatalogHelper $catalogHelper
     * @param ProductResource $productResource
     */
    public function __construct(
        private Data $helper,
        private Unit $unit,
        private ReferenceUnitResolver $referenceResolver,
        private ChildResolver $childResolver,
        private PriceCurrencyInterface $priceCurrency,
        private TaxConfig $taxConfig,
        private CatalogHelper $catalogHelper,
        private ProductResource $productResource
    ) {
    }

    /**
     * @param float $priceInclTax
     * @param float $priceExclTax
     * @param float $netQty
     * @param string $unitCode
     * @param int $storeId
     * @return UnitPriceResult|null
     */
    public function calculate($priceInclTax, $priceExclTax, $netQty, $unitCode, $storeId)
    {
        return $this->compute(
            (float) $priceInclTax,
            (float) $priceExclTax,
            (float) $netQty,
            (string) $unitCode,
            (int) $storeId,
            $this->getCatalogMode($storeId),
            $this->getCurrencyCode($storeId)
        );
    }

    /**
     * @param Product $product
     * @param int $storeId
     * @param bool $withBundle
     * @return UnitPriceResult|null
     */
    public function calculateForProduct($product, $storeId, $withBundle = false)
    {
        $storeId = (int) $storeId;
        $type = $product->getTypeId();
        if (!in_array($type, [self::TYPE_SIMPLE, self::TYPE_CONFIGURABLE, self::TYPE_BUNDLE], true)) {
            return null;
        }
        if ($type === self::TYPE_BUNDLE && !$withBundle) {
            return null;
        }
        if (!$this->helper->isEnabled($storeId)) {
            return null;
        }
        if ($type === self::TYPE_CONFIGURABLE) {
            $child = $this->childResolver->getLowestPriceChild($product);
            if (!$child || $child->getTypeId() !== self::TYPE_SIMPLE) {
                return null;
            }
            $data = $this->childResolver->getChildUnitData($child->getId()) ?? $this->readUnitData($child);

            return $this->forSimpleData($child, $data, $storeId);
        }
        if ($type === self::TYPE_BUNDLE) {
            return $this->calculateForBundleProduct($product, $storeId);
        }

        return $this->forSimpleData($product, $this->readUnitData($product), $storeId);
    }

    /**
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @return UnitPriceResult|null
     */
    public function calculateForQuoteItem($item)
    {
        if ($item->getParentItem()) {
            return null;
        }
        $quote = $item->getQuote();
        $storeId = (int) ($quote ? $quote->getStoreId() : $item->getStoreId());
        $product = $item->getProduct();
        $type = $product->getTypeId();
        if (!in_array($type, [self::TYPE_SIMPLE, self::TYPE_CONFIGURABLE, self::TYPE_BUNDLE], true)) {
            return null;
        }
        if (!$this->helper->isEnabled($storeId)) {
            return null;
        }
        $currency = $quote && $quote->getQuoteCurrencyCode()
            ? (string) $quote->getQuoteCurrencyCode() : $this->getCurrencyCode($storeId);
        $mode = $this->getCartMode($storeId);
        $qty = (float) $item->getQty();
        if ($qty <= 0) {
            return null;
        }

        if ($type === self::TYPE_BUNDLE) {
            $content = $this->getBundleItemContent($item, $qty);
            if ($content === null) {
                return null;
            }
            [$incl, $excl] = $this->getRowPrices($item, $qty);
            $unitBase = (float) $item->getBaseRowTotal() / $qty;

            return $this->computeForItem(
                $item,
                $product,
                $incl,
                $excl,
                $unitBase,
                $content['qty'],
                $content['unit'],
                $storeId,
                $mode,
                $currency
            );
        }

        $source = $product;
        if ($type === self::TYPE_CONFIGURABLE) {
            $children = $item->getChildren();
            $childItem = $children ? reset($children) : null;
            if (!$childItem) {
                return null;
            }
            $source = $childItem->getProduct();
            if ($source->getTypeId() !== self::TYPE_SIMPLE) {
                return null;
            }
        }
        $data = $this->readUnitData($source);
        if ($data === null) {
            return null;
        }
        $incl = (float) $item->getPriceInclTax();
        if ($incl <= 0) {
            $incl = (float) $item->getRowTotalInclTax() / $qty;
        }

        return $this->computeForItem(
            $item,
            $product,
            $incl,
            $this->getItemPriceExcl($item, $storeId, $currency),
            (float) $item->getPrice(),
            $data['qty'],
            $data['code'],
            $storeId,
            $mode,
            $currency
        );
    }

    /**
     * @param float $incl
     * @param float $excl
     * @param float $netQty
     * @param string $unitCode
     * @param int $storeId
     * @param string $mode
     * @param string $currency
     * @return UnitPriceResult|null
     */
    private function compute($incl, $excl, $netQty, $unitCode, $storeId, $mode, $currency)
    {
        if (!$this->helper->isEnabled($storeId)) {
            return null;
        }
        $group = $this->unit->getGroup($unitCode);
        if ($netQty <= 0 || $group === null) {
            return null;
        }
        $main = $mode === UnitPriceResult::TAX_EXCL ? $excl : $incl;
        if ($main <= 0) {
            return null;
        }
        if ($group === Data::GROUP_PIECE && abs($netQty - 1.0) < 1e-9) {
            return null;
        }
        $ref = $this->referenceResolver->resolve($group, $storeId);
        $netInRef = $this->unit->convert($netQty, $unitCode, $ref['code']);
        if ($netInRef === null || $netInRef <= 0) {
            return null;
        }
        $value = $this->priceCurrency->round($main / $netInRef * $ref['qty']);
        $valueExcl = null;
        if ($mode === UnitPriceResult::TAX_BOTH) {
            $valueExcl = $this->priceCurrency->round($excl / $netInRef * $ref['qty']);
        }

        return new UnitPriceResult((float) $value, $valueExcl, $mode, (float) $ref['qty'], $ref['code'], $currency);
    }

    /**
     * @param Product $product
     * @param array|null $data
     * @param int $storeId
     * @return UnitPriceResult|null
     */
    private function forSimpleData($product, $data, $storeId)
    {
        if ($data === null || !$data['enabled'] || !$data['qty'] || !$data['code']) {
            return null;
        }
        [$incl, $excl] = $this->getProductAmounts($product, $storeId);

        return $this->compute(
            $incl,
            $excl,
            $data['qty'],
            $data['code'],
            $storeId,
            $this->getCatalogMode($storeId),
            $this->getCurrencyCode($storeId)
        );
    }

    /**
     * @param Product $product
     * @param int $storeId
     * @return UnitPriceResult|null
     */
    private function calculateForBundleProduct($product, $storeId)
    {
        $selections = $this->getBundleDefaultSelections($product);
        if (!$selections) {
            return null;
        }
        $content = [];
        [$incl, $excl] = $this->getBundleBaseAmounts($product, $storeId);
        foreach ($selections as $selection) {
            /** @var Product $selectionProduct */
            $selectionProduct = $selection['product'];
            if ($selectionProduct->getTypeId() !== self::TYPE_SIMPLE) {
                return null;
            }
            $data = $this->readUnitData($selectionProduct);
            if ($data === null) {
                return null;
            }
            $content[] = ['qty' => $data['qty'], 'unit' => $data['code'], 'selection_qty' => $selection['qty']];
            [$i, $x] = $this->getBundleSelectionAmounts($product, $selectionProduct, $selection['qty'], $storeId);
            $incl += $i;
            $excl += $x;
        }
        $total = $this->childResolver->getBundleNetContent($content);
        if ($total === null) {
            return null;
        }

        return $this->compute(
            $incl,
            $excl,
            $total['qty'],
            $total['unit'],
            $storeId,
            $this->getCatalogMode($storeId),
            $this->getCurrencyCode($storeId)
        );
    }

    /**
     * @param Product $product
     * @param int $storeId
     * @return array [incl, excl]
     */
    protected function getBundleBaseAmounts($product, $storeId)
    {
        if ((int) $product->getPriceType() !== self::PRICE_TYPE_FIXED) {
            return [0.0, 0.0];
        }
        $base = (float) $product->getPriceInfo()->getPrice(self::BASE_PRICE)->getValue();

        return [
            (float) $this->catalogHelper->getTaxPrice($product, $base, true, null, null, null, $storeId),
            (float) $this->catalogHelper->getTaxPrice($product, $base, false, null, null, null, $storeId),
        ];
    }

    /**
     * @param Product $bundle
     * @param Product $selectionProduct
     * @param float $selectionQty
     * @param int $storeId
     * @return array [incl, excl]
     */
    protected function getBundleSelectionAmounts($bundle, $selectionProduct, $selectionQty, $storeId)
    {
        /** @var \Magento\Bundle\Model\Product\Price $priceModel */
        $priceModel = $bundle->getPriceModel();
        $price = (float) $priceModel->getSelectionFinalTotalPrice(
            $bundle,
            $selectionProduct,
            1.0,
            $selectionQty,
            true,
            true
        );
        $price = (float) $this->priceCurrency->convert($price, $storeId);
        $taxItem = (int) $bundle->getPriceType() === self::PRICE_TYPE_FIXED ? $bundle : $selectionProduct;

        return [
            (float) $this->catalogHelper->getTaxPrice($taxItem, $price, true, null, null, null, $storeId),
            (float) $this->catalogHelper->getTaxPrice($taxItem, $price, false, null, null, null, $storeId),
        ];
    }

    /**
     * @param Product $product
     * @return array|null
     */
    protected function getBundleDefaultSelections($product)
    {
        /** @var \Magento\Bundle\Model\Product\Type $typeInstance */
        $typeInstance = $product->getTypeInstance();
        $optionIds = $typeInstance->getOptionsIds($product);
        if (!$optionIds) {
            return null;
        }
        $required = [];
        foreach ($typeInstance->getOptionsCollection($product) as $option) {
            if ($option->getRequired()) {
                $required[(int) $option->getId()] = true;
            }
        }
        $collection = $typeInstance->getSelectionsCollection($optionIds, $product);
        $collection->addAttributeToSelect([Data::ATTR_QTY, Data::ATTR_TYPE, Data::ATTR_ENABLED]);
        $result = [];
        foreach ($collection as $selection) {
            if (!$selection->getIsDefault()) {
                continue;
            }
            unset($required[(int) $selection->getOptionId()]);
            $result[] = ['product' => $selection, 'qty' => (float) $selection->getSelectionQty()];
        }

        return $required ? null : $result;
    }

    /**
     * @param Product $product
     * @return array|null ['qty' => float, 'code' => string, 'enabled' => true]
     */
    private function readUnitData($product)
    {
        $this->loadMissingUnitData($product);
        $enabled = $product->getData(Data::ATTR_ENABLED);
        if ($enabled !== null && $enabled !== '' && (int) $enabled === 0) {
            return null;
        }
        $qty = $product->getData(Data::ATTR_QTY);
        $typeId = $product->getData(Data::ATTR_TYPE);
        if ($qty === null || $qty === '' || !is_numeric($qty) || (float) $qty <= 0
            || $typeId === null || $typeId === ''
        ) {
            return null;
        }
        $code = $this->unit->getCodeByOptionId($typeId);

        return $code === null ? null : ['qty' => (float) $qty, 'code' => $code, 'enabled' => true];
    }

    /**
     * @param Product $product
     * @param int $storeId
     * @return array
     */
    private function getProductAmounts($product, $storeId)
    {
        $amount = $product->getPriceInfo()->getPrice(self::FINAL_PRICE)->getAmount();
        $incl = (float) $amount->getValue();
        $excl = (float) $amount->getBaseAmount();

        $store = $product->getStore();
        if ($store && $store->getBaseCurrencyCode() !== $this->getCurrencyCode($storeId)) {
            $excl = (float) $this->priceCurrency->round($excl);
        }

        return [$incl, $excl];
    }

    /**
     * @param Product $product
     * @return void
     */
    private function loadMissingUnitData($product)
    {
        if (!$product->getId() || $product->hasData(Data::ATTR_QTY)) {
            return;
        }
        $raw = $this->productResource->getAttributeRawValue(
            $product->getId(),
            [Data::ATTR_QTY, Data::ATTR_TYPE, Data::ATTR_ENABLED],
            (int) $product->getStoreId()
        );
        $raw = is_array($raw) ? $raw : [];
        foreach ([Data::ATTR_QTY, Data::ATTR_TYPE, Data::ATTR_ENABLED] as $code) {
            $product->setData($code, $raw[$code] ?? null);
        }
    }

    /**
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @param int $storeId
     * @param string $currency
     * @return float
     */
    private function getItemPriceExcl($item, $storeId, $currency)
    {
        $customPrice = $item->getCustomPrice();
        if ($customPrice !== null && $customPrice !== '') {
            return (float) $customPrice;
        }

        return (float) $this->priceCurrency->round(
            $this->priceCurrency->convert((float) $item->getPrice(), $storeId, $currency)
        );
    }

    /**
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @param Product $optionProduct
     * @param float $incl
     * @param float $excl
     * @param float $unitBase
     * @param float $netQty
     * @param string $unitCode
     * @param int $storeId
     * @param string $mode
     * @param string $currency
     * @return UnitPriceResult|null
     */
    private function computeForItem(
        $item,
        $optionProduct,
        $incl,
        $excl,
        $unitBase,
        $netQty,
        $unitCode,
        $storeId,
        $mode,
        $currency
    ) {
        $customPrice = $item->getCustomPrice();
        if ($customPrice === null || $customPrice === '') {
            [$fixed, $percent] = $this->getOptionParts($optionProduct);
            if ($fixed > 0 || $percent > 0) {
                if ($this->taxConfig->priceIncludesTax($storeId)) {
                    $fixedConverted = (float) $this->priceCurrency->round(
                        $this->priceCurrency->convert($fixed, $storeId, $currency)
                    );
                    $inclSurcharge = $this->solveSurcharge($incl, $fixedConverted, $percent);
                    $exclSurcharge = $inclSurcharge / (1 + max(0.0, (float) $item->getTaxPercent()) / 100);
                    $incl = max(0.0, $incl - $inclSurcharge);
                    $excl = max(0.0, $excl - $exclSurcharge);
                } else {
                    $surcharge = $this->solveSurcharge($unitBase, $fixed, $percent);
                    if ($surcharge > 0 && $excl > 0) {
                        $surchargeConverted = (float) $this->priceCurrency->round(
                            $this->priceCurrency->convert($surcharge, $storeId, $currency)
                        );
                        $newExcl = max(0.0, $excl - $surchargeConverted);
                        $incl = $incl * $newExcl / $excl;
                        $excl = $newExcl;
                    }
                }
            }
        }

        return $this->compute($incl, $excl, $netQty, $unitCode, $storeId, $mode, $currency);
    }

    /**
     * @param Product $product
     * @return array [fixed, percent]
     */
    private function getOptionParts($product)
    {
        $optionIds = $product->getCustomOption('option_ids');
        if (!$optionIds || !$optionIds->getValue()) {
            return [0.0, 0.0];
        }
        $fixed = 0.0;
        $percent = 0.0;
        foreach (explode(',', (string) $optionIds->getValue()) as $id) {
            $option = $product->getOptionById($id);
            $custom = $product->getCustomOption('option_' . $id);
            if (!$option || !$custom) {
                continue;
            }
            $priced = [];
            if ($option->getGroupByType() === Option::OPTION_GROUP_SELECT) {
                foreach (explode(',', (string) $custom->getValue()) as $valueId) {
                    $valueObj = $option->getValueById($valueId);
                    if ($valueObj) {
                        $priced[] = [(float) $valueObj->getPrice(false), $valueObj->getPriceType()];
                    }
                }
            } else {
                $priced[] = [(float) $option->getPrice(), $option->getPriceType()];
            }
            foreach ($priced as [$price, $priceType]) {
                if ($priceType === 'percent') {
                    $percent += $price;
                } else {
                    $fixed += $price;
                }
            }
        }

        return [$fixed, $percent];
    }

    /**
     * @param float $total
     * @param float $fixed
     * @param float $percent
     * @return float
     */
    private function solveSurcharge($total, $fixed, $percent)
    {
        if ($percent == 0.0) {
            return min($fixed, max(0.0, $total));
        }
        $basePrice = ($total - $fixed) / (1 + $percent / 100);

        return max(0.0, min($total, $total - $basePrice));
    }

    /**
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @param float $parentQty
     * @return array|null ['qty' => float, 'unit' => string]
     */
    private function getBundleItemContent($item, $parentQty)
    {
        $children = $item->getChildren();
        if (!$children) {
            return null;
        }
        $selections = [];
        foreach ($children as $childItem) {
            $childProduct = $childItem->getProduct();
            if ($childProduct->getTypeId() !== self::TYPE_SIMPLE) {
                return null;
            }
            $data = $this->readUnitData($childProduct);
            if ($data === null) {
                return null;
            }
            $selections[] = [
                'qty' => $data['qty'],
                'unit' => $data['code'],
                'selection_qty' => $this->getSelectionQty($item, $childItem, $parentQty),
            ];
        }

        return $this->childResolver->getBundleNetContent($selections);
    }

    /**
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $childItem
     * @param float $parentQty
     * @return float
     */
    private function getSelectionQty($item, $childItem, $parentQty)
    {
        $selectionId = $childItem->getProduct()->getCustomOption('selection_id');
        if ($selectionId && $selectionId->getValue()) {
            $option = $item->getProduct()->getCustomOption('selection_qty_' . $selectionId->getValue());
            if ($option && is_numeric($option->getValue()) && (float) $option->getValue() > 0) {
                return (float) $option->getValue();
            }
        }

        return (float) $childItem->getQty() / $parentQty;
    }

    /**
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @param float $qty
     * @return array
     */
    private function getRowPrices($item, $qty)
    {
        return [(float) $item->getRowTotalInclTax() / $qty, (float) $item->getRowTotal() / $qty];
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function getCatalogMode($storeId)
    {
        return $this->modeFromType((int) $this->taxConfig->getPriceDisplayType($storeId));
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function getCartMode($storeId)
    {
        if ($this->taxConfig->displayCartPricesInclTax($storeId)) {
            return UnitPriceResult::TAX_INCL;
        }

        return $this->taxConfig->displayCartPricesExclTax($storeId)
            ? UnitPriceResult::TAX_EXCL : UnitPriceResult::TAX_BOTH;
    }

    /**
     * @param int $type 1 excl, 2 incl, 3 both
     * @return string
     */
    private function modeFromType($type)
    {
        if ($type === TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX) {
            return UnitPriceResult::TAX_EXCL;
        }

        return $type === TaxConfig::DISPLAY_TYPE_BOTH ? UnitPriceResult::TAX_BOTH : UnitPriceResult::TAX_INCL;
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function getCurrencyCode($storeId)
    {
        return (string) $this->priceCurrency->getCurrency($storeId)->getCurrencyCode();
    }
}
