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

namespace Mageplaza\UnitPrice\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use Mageplaza\UnitPrice\Model\Formatter;
use Psr\Log\LoggerInterface;

class CartItemUnitPrice implements ResolverInterface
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
     * @inheritdoc
     */
    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        /** @var \Magento\GraphQl\Model\Query\ContextInterface $context */
        try {
            if (!isset($value['model'])) {
                return null;
            }
            $result = $this->calculator->calculateForQuoteItem($value['model']);
            if (!$result instanceof UnitPriceResult) {
                return null;
            }
            $storeId = (int) $context->getExtensionAttributes()->getStore()->getId();
            $label = $this->formatter->format($result, $storeId);
            if ($label === '') {
                return null;
            }
            $currency = $result->getCurrencyCode();
            $excl = $result->getValueExclTax();

            return [
                'value' => ['value' => $result->getValue(), 'currency' => $currency],
                'value_excl_tax' => $result->getTaxMode() === UnitPriceResult::TAX_BOTH && $excl !== null
                    ? ['value' => $excl, 'currency' => $currency] : null,
                'reference_qty' => $result->getRefQty(),
                'reference_unit' => $result->getRefUnit(),
                'label' => $label,
            ];
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice CartItemUnitPrice::resolve: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return null;
        }
    }
}
