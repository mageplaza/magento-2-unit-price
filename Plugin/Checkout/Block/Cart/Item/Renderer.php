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

namespace Mageplaza\UnitPrice\Plugin\Checkout\Block\Cart\Item;

use Magento\Checkout\Block\Cart\Item\Renderer as ItemRenderer;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Formatter;
use Psr\Log\LoggerInterface;

class Renderer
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
     * @param ItemRenderer $subject
     * @param string $result
     * @param \Magento\Quote\Model\Quote\Item\AbstractItem $item
     * @return string
     */
    public function afterGetUnitPriceHtml(ItemRenderer $subject, $result, $item)
    {
        try {
            $unitPrice = $this->calculator->calculateForQuoteItem($item);
            if ($unitPrice === null) {
                return $result;
            }

            return $result . $this->formatter->toInlineHtml($unitPrice, (int) $item->getProductId());
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice Renderer::afterGetUnitPriceHtml: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result;
        }
    }
}
