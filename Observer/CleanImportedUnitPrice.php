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
use Mageplaza\UnitPrice\Model\Cache\ProductCleaner;
use Psr\Log\LoggerInterface;

class CleanImportedUnitPrice implements ObserverInterface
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
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        try {
            $adapter = $observer->getEvent()->getData('adapter');
            $bunch = $observer->getEvent()->getData('bunch');
            if (!$adapter || !is_array($bunch)) {
                return;
            }
            $ids = [];
            foreach ($bunch as $row) {
                if (!is_array($row) || empty($row['sku']) || !$this->cleaner->hasUnitData($row)) {
                    continue;
                }
                $data = $adapter->getNewSku((string) $row['sku']);
                if (is_array($data) && !empty($data['entity_id'])) {
                    $ids[] = (int) $data['entity_id'];
                }
            }
            $this->cleaner->clean($ids);
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice CleanImportedUnitPrice: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
