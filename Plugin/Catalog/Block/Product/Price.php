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

namespace Mageplaza\UnitPrice\Plugin\Catalog\Block\Product;

use Magento\Catalog\Block\Product\Price as Subject;
use Mageplaza\UnitPrice\ViewModel\UnitPrice;
use Psr\Log\LoggerInterface;

class Price
{
    private const BLOCK_NAME = 'product.info.price';
    private const CONFIGURABLE_CHILD = 'mp_unit_price.configurable';

    /**
     * @param UnitPrice $viewModel
     * @param LoggerInterface $logger
     */
    public function __construct(
        private UnitPrice $viewModel,
        private LoggerInterface $logger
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
            if (!is_string($result) || trim($result) === '' || $subject->getNameInLayout() !== self::BLOCK_NAME) {
                return $result;
            }

            $product = $subject->getProduct();
            if ($product && $this->hasUnitPrice($result, (int) $product->getId())) {
                return $result;
            }

            return $result
                . $this->viewModel->getProductHtml($product)
                . $subject->getChildHtml(self::CONFIGURABLE_CHILD);
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice Product Price::afterToHtml: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result;
        }
    }

    /**
     * @param string $html
     * @param int $productId
     * @return bool
     */
    private function hasUnitPrice($html, $productId)
    {
        return str_contains($html, 'data-role="mp-unit-price" data-product-id="' . $productId . '"');
    }
}
