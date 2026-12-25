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

namespace Mageplaza\UnitPrice\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\ChildResolver;
use Mageplaza\UnitPrice\Model\Formatter;
use Mageplaza\UnitPrice\Model\OrderSnapshot;
use Mageplaza\UnitPrice\Model\Unit;
use Psr\Log\LoggerInterface;

class UnitPrice implements ArgumentInterface
{
    private const SKIPPED_TYPES = ['configurable', 'bundle'];

    /**
     * @param OrderSnapshot $orderSnapshot
     * @param Formatter $formatter
     * @param Escaper $escaper
     * @param LoggerInterface $logger
     * @param Data $helper
     * @param Calculator $calculator
     * @param ChildResolver $childResolver
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private OrderSnapshot $orderSnapshot,
        private Formatter $formatter,
        private Escaper $escaper,
        private LoggerInterface $logger,
        private Data $helper,
        private Calculator $calculator,
        private ChildResolver $childResolver,
        private StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param \Magento\Catalog\Model\Product|null $product
     * @return string
     */
    public function getProductHtml($product)
    {
        try {
            if (!$product || in_array($product->getTypeId(), self::SKIPPED_TYPES, true)) {
                return '';
            }
            $storeId = (int) $this->storeManager->getStore()->getId();
            if (!$this->helper->isEnabled($storeId)) {
                return '';
            }

            return $this->formatter->toHtml(
                $this->calculator->calculateForProduct($product, $storeId),
                (int) $product->getId()
            );
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice ViewModel UnitPrice::getProductHtml: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return '';
        }
    }

    /**
     * Texts and prices for the Hyvä configurable product page, same content as the Luma mpUnitPrice config.
     *
     * @param \Magento\Catalog\Model\Product|null $product
     * @return array ['texts' => [childId|'default' => string], 'prices' => [childId => float]], empty when hidden
     */
    public function getConfigurableData($product)
    {
        try {
            if (!$product || $product->getTypeId() !== 'configurable') {
                return [];
            }
            $storeId = (int) $this->storeManager->getStore()->getId();
            if (!$this->helper->isEnabled($storeId)) {
                return [];
            }
            $this->childResolver->preload([(int) $product->getId()], $storeId);
            $texts = [];
            $prices = [];
            /** @var \Magento\ConfigurableProduct\Model\Product\Type\Configurable $typeInstance */
            $typeInstance = $product->getTypeInstance();
            /** @var \Magento\Catalog\Model\Product $child */
            foreach ($typeInstance->getUsedProducts($product) as $child) {
                $this->fillUnitData($child);
                $id = (string) $child->getId();
                $texts[$id] = $this->getText($this->calculator->calculateForProduct($child, $storeId), $storeId);
                $prices[$id] = (float) $child->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            }
            $texts['default'] = $this->getText($this->calculator->calculateForProduct($product, $storeId), $storeId);

            return ['texts' => $texts, 'prices' => $prices];
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice ViewModel UnitPrice::getConfigurableData: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return [];
        }
    }

    /**
     * @param object|null $item Order, invoice or credit memo item
     * @return string
     */
    public function getOrderItemHtml($item)
    {
        $text = $this->getOrderItemText($item);

        return $text === ''
            ? ''
            : '<span class="' . Formatter::CSS_CLASS . '">' . $this->escaper->escapeHtml($text) . '</span>';
    }

    /**
     * @param object|null $item
     * @return string
     */
    public function getOrderItemText($item)
    {
        try {
            if (!$item) {
                return '';
            }
            if (!$this->isOrderItem($item) && is_callable([$item, 'getOrderItem'])) {
                $item = $item->getOrderItem();
            }
            if (!$item) {
                return '';
            }
            $object = $this->orderSnapshot->readObject($item);
            if ($object === null) {
                return '';
            }
            $order = $item->getOrder();
            $storeId = $order ? $order->getStoreId() : $item->getStoreId();
            if (!$this->helper->isEnabled($storeId)) {
                return '';
            }

            return $this->formatter->formatSnapshot((string) json_encode($object), $storeId);
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice ViewModel UnitPrice::getOrderItemText: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return '';
        }
    }

    /**
     * @param object $item
     * @return bool
     */
    private function isOrderItem($item)
    {
        return $item instanceof \Magento\Sales\Model\Order\Item;
    }

    /**
     * @param \Mageplaza\UnitPrice\Model\Data\UnitPriceResult|null $result
     * @param int $storeId
     * @return string plain text, the template prints it with x-text
     */
    private function getText($result, $storeId)
    {
        return $result === null ? '' : $this->formatter->format($result, $storeId);
    }

    /**
     * @param \Magento\Catalog\Model\Product $child
     * @return void
     */
    private function fillUnitData($child)
    {
        $data = $this->childResolver->getChildUnitData($child->getId());
        if ($data === null) {
            $child->setData(Data::ATTR_QTY, null);
            $child->setData(Data::ATTR_TYPE, null);
            $child->setData(Data::ATTR_ENABLED, null);

            return;
        }
        $optionId = $data['code'] === null ? false : array_search($data['code'], Unit::OPTIONS, true);
        $child->setData(Data::ATTR_QTY, $data['qty']);
        $child->setData(Data::ATTR_TYPE, $optionId === false ? null : $optionId);
        $child->setData(Data::ATTR_ENABLED, $data['enabled'] ? 1 : 0);
    }
}
