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

namespace Mageplaza\UnitPrice\Plugin\Checkout\CustomerData;

use Magento\Checkout\CustomerData\ItemPoolInterface;
use Magento\Quote\Model\Quote\Item;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Formatter;
use Psr\Log\LoggerInterface;

class ItemPool
{
    /**
     * @param Calculator $calculator
     * @param Formatter $formatter
     * @param LoggerInterface $logger
     */
    public function __construct(
        private Calculator $calculator,
        private Formatter $formatter,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param ItemPoolInterface $subject
     * @param array $result
     * @param Item $item
     * @return array
     */
    public function afterGetItemData(ItemPoolInterface $subject, $result, $item)
    {
        try {
            if (!is_array($result)) {
                return $result;
            }
            $unitPrice = $this->calculator->calculateForQuoteItem($item);
            if ($unitPrice === null) {
                return $result;
            }
            $text = $this->formatter->format($unitPrice);
            if ($text === '') {
                return $result;
            }
            $result['mp_unit_price'] = $text;
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice ItemPool::afterGetItemData: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        return $result;
    }
}
