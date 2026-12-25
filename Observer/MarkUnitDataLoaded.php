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

namespace Mageplaza\UnitPrice\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mageplaza\UnitPrice\Helper\Data;
use Psr\Log\LoggerInterface;

class MarkUnitDataLoaded implements ObserverInterface
{
    /**
     * @param LoggerInterface $logger
     */
    public function __construct(
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        try {
            /** @var \Magento\Catalog\Model\ResourceModel\Product\Collection|null $collection */
            $collection = $observer->getEvent()->getData('collection');
            if (!$collection || !method_exists($collection, 'isAttributeAdded')) {
                return;
            }
            $codes = [];
            foreach ([Data::ATTR_QTY, Data::ATTR_TYPE, Data::ATTR_ENABLED] as $code) {
                if ($collection->isAttributeAdded($code)) {
                    $codes[] = $code;
                }
            }
            if (count($codes) !== 3) {
                return;
            }
            foreach ($collection->getItems() as $product) {
                foreach ($codes as $code) {
                    if (!$product->hasData($code)) {
                        $product->setData($code, null);
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice MarkUnitDataLoaded::execute: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
