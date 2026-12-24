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

use Magento\Checkout\CustomerData\Cart as CartSection;
use Magento\Framework\Escaper;
use Mageplaza\UnitPrice\Model\Formatter;
use Psr\Log\LoggerInterface;

class Cart
{
    private const MARKER = 'data-role="mp-unit-price"';

    /**
     * @param Escaper $escaper
     * @param LoggerInterface $logger
     */
    public function __construct(
        private Escaper $escaper,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param CartSection $subject
     * @param array $result
     * @return array
     */
    public function afterGetSectionData(CartSection $subject, $result)
    {
        try {
            if (!is_array($result) || empty($result['items']) || !is_array($result['items'])) {
                return $result;
            }
            foreach ($result['items'] as $key => $itemData) {
                $text = $itemData['mp_unit_price'] ?? '';
                $price = (string) ($itemData['product_price'] ?? '');
                if ($text === '' || !is_string($text) || strpos($price, self::MARKER) !== false) {
                    continue;
                }
                $result['items'][$key]['product_price'] = $price
                    . '<div class="' . Formatter::CSS_CLASS . '" ' . self::MARKER . ' data-product-id="'
                    . (int) ($itemData['product_id'] ?? 0) . '">'
                    . $this->escaper->escapeHtml($text) . '</div>';
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice CustomerData\\Cart::afterGetSectionData: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        return $result;
    }
}
