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

namespace Mageplaza\UnitPrice\Plugin\Bundle\Block\Sales\Order\Items;

use Magento\Bundle\Block\Sales\Order\Items\Renderer as Subject;
use Mageplaza\UnitPrice\ViewModel\UnitPrice;
use Psr\Log\LoggerInterface;

class Renderer
{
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
     * @param array $result
     * @return array
     */
    public function afterGetItemOptions(Subject $subject, $result)
    {
        try {
            $item = $subject->getItem();
            if (!is_array($result) || !$item) {
                return $result;
            }
            $orderItem = is_callable([$item, 'getOrderItem']) && $item->getOrderItem() ? $item->getOrderItem() : $item;
            if ($orderItem->getParentItem() || $orderItem->getProductType() !== 'bundle') {
                return $result;
            }
            $text = $this->viewModel->getOrderItemText($orderItem);
            if ($text !== '') {
                $result[] = ['label' => (string) __('Unit Price'), 'value' => $text];
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice Bundle Renderer::afterGetItemOptions: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result;
        }
    }
}
