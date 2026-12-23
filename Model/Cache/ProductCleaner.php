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

namespace Mageplaza\UnitPrice\Model\Cache;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\CacheInterface;
use Mageplaza\UnitPrice\Helper\Data;

class ProductCleaner
{
    public const UNIT_ATTRIBUTES = [Data::ATTR_QTY, Data::ATTR_TYPE, Data::ATTR_ENABLED];

    /**
     * @param CacheInterface $cache
     */
    public function __construct(
        private CacheInterface $cache
    ) {
    }

    /**
     * @param array $data
     * @return bool
     */
    public function hasUnitData(array $data)
    {
        foreach (self::UNIT_ATTRIBUTES as $code) {
            if (array_key_exists($code, $data)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int[] $productIds
     * @return void
     */
    public function clean(array $productIds)
    {
        $tags = [];
        foreach (array_unique(array_map('intval', $productIds)) as $id) {
            if ($id > 0) {
                $tags[] = Product::CACHE_TAG . '_' . $id;
            }
        }
        if ($tags) {
            $this->cache->clean($tags);
        }
    }
}
