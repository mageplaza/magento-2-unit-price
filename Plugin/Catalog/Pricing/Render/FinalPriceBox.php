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

namespace Mageplaza\UnitPrice\Plugin\Catalog\Pricing\Render;

use Magento\Catalog\Pricing\Render\FinalPriceBox as Subject;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Pricing\Render;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Model\StoreManagerInterface;
use Mageplaza\UnitPrice\Helper\Data;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Formatter;
use Psr\Log\LoggerInterface;

class FinalPriceBox
{
    private const PRICE_CODE = 'final_price';
    private const FLAG = 'mp_unit_price_done';
    private const CLONE_SUFFIX = '_clone';
    private const TYPE_CONFIGURABLE = 'configurable';
    private const TYPE_BUNDLE = 'bundle';
    private const CACHE_PREFIX = 'MP_UNIT_PRICE_';
    private const CACHE_MARKER = 'mp:';
    private const CACHE_LIFETIME = 86400;
    private const REFERENCE_GROUPS = [
        Data::GROUP_WEIGHT,
        Data::GROUP_VOLUME,
        Data::GROUP_LENGTH,
        Data::GROUP_AREA,
        Data::GROUP_PIECE,
    ];

    /**
     * @param Calculator $calculator
     * @param Formatter $formatter
     * @param Data $helper
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     * @param CacheInterface $cache
     * @param StateInterface $cacheState
     */
    public function __construct(
        private Calculator $calculator,
        private Formatter $formatter,
        private Data $helper,
        private StoreManagerInterface $storeManager,
        private LoggerInterface $logger,
        private CacheInterface $cache,
        private StateInterface $cacheState
    ) {
    }

    /**
     * @param Subject $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml(Subject $subject, $result)
    {
        try {
            if (!is_string($result) || trim($result) === '') {
                return $result;
            }
            if ($subject->getPrice()->getPriceCode() !== self::PRICE_CODE
                || $subject->getData(self::FLAG)
                || $subject->getData('price_id_suffix') === self::CLONE_SUFFIX
            ) {
                return $result;
            }
            $html = $this->getHtml($subject);
            if ($html === '') {
                return $result;
            }
            $subject->setData(self::FLAG, true);

            return $result . $html;
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice FinalPriceBox::afterToHtml: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result;
        }
    }

    /**
     * @param Subject $subject
     * @return string
     */
    private function getHtml($subject)
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->helper->isEnabled($storeId)) {
            return '';
        }
        $isView = $subject->getData('zone') === Render::ZONE_ITEM_VIEW;
        if ($subject->getSaleableItem()->getTypeId() === self::TYPE_BUNDLE && !$isView) {
            return '';
        }
        if (!$this->cacheState->isEnabled(AbstractBlock::CACHE_GROUP)
            || ($subject->hasData('cache_lifetime') && !$subject->getData('cache_lifetime'))
        ) {
            return $this->buildHtml($subject, $storeId);
        }
        $key = $this->getCacheKey($subject, $storeId);
        $cached = $this->cache->load($key);
        if (is_string($cached) && str_starts_with($cached, self::CACHE_MARKER)) {
            return substr($cached, strlen(self::CACHE_MARKER));
        }
        $html = $this->buildHtml($subject, $storeId);
        $this->cache->save(
            self::CACHE_MARKER . $html,
            $key,
            $this->getCacheTags($subject),
            self::CACHE_LIFETIME
        );

        return $html;
    }

    /**
     * @param Subject $subject
     * @return array
     */
    private function getCacheTags($subject)
    {
        $tags = (array) ($subject->getData('cache_tags') ?: []);
        $tags[] = AbstractBlock::CACHE_GROUP;

        return array_values(array_unique(array_merge($tags, (array) $subject->getIdentities())));
    }

    /**
     * @param Subject $subject
     * @param int $storeId
     * @return string
     */
    private function getCacheKey($subject, $storeId)
    {
        $parts = [$subject->getCacheKey(), (string) $subject->getData('zone')];
        foreach (self::REFERENCE_GROUPS as $group) {
            $parts[] = $this->helper->getReferenceOverride($group, $storeId);
        }

        return self::CACHE_PREFIX . hash('sha256', implode('|', $parts));
    }

    /**
     * @param Subject $subject
     * @param int $storeId
     * @return string
     */
    private function buildHtml($subject, $storeId)
    {
        $product = $subject->getSaleableItem();
        $type = $product->getTypeId();
        $isView = $subject->getData('zone') === Render::ZONE_ITEM_VIEW;
        $isBundle = $type === self::TYPE_BUNDLE;
        if ($isBundle && !$isView) {
            return '';
        }
        $placeholder = $type === self::TYPE_CONFIGURABLE || ($isBundle && $isView);
        $unitPrice = $this->calculator->calculateForProduct($product, $storeId, $isBundle);

        return $this->formatter->toHtml($unitPrice, (int) $product->getId(), $placeholder);
    }
}
