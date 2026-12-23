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

namespace Mageplaza\UnitPrice\Plugin\Catalog\Model\Product;

use Magento\Catalog\Model\Product\Action as Subject;
use Mageplaza\UnitPrice\Model\Cache\ProductCleaner;
use Psr\Log\LoggerInterface;

class Action
{
    /**
     * @param ProductCleaner $cleaner
     * @param LoggerInterface $logger
     */
    public function __construct(
        private ProductCleaner $cleaner,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param Subject $subject
     * @param Subject $result
     * @param array $productIds
     * @param array $attrData
     * @param int $storeId
     * @return Subject
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterUpdateAttributes(Subject $subject, $result, $productIds, $attrData, $storeId)
    {
        try {
            if (is_array($attrData) && is_array($productIds) && $this->cleaner->hasUnitData($attrData)) {
                $this->cleaner->clean($productIds);
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice Product Action::afterUpdateAttributes: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        return $result;
    }
}
