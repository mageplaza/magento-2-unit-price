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

namespace Mageplaza\UnitPrice\Plugin\CatalogImportExport\Model\Import\Product;

use Closure;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\CatalogImportExport\Model\Import\Product\Validator as ImportValidator;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\ImportExport\Model\Import;
use Mageplaza\UnitPrice\Helper\Data;
use Psr\Log\LoggerInterface;

class Validator
{
    private const MAX_DECIMALS = 4;
    private const LIMIT        = 1000000;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var EavConfig
     */
    private $eavConfig;

    /**
     * @var MetadataPool
     */
    private $metadataPool;

    /**
     * @var array|null
     */
    private $stored;

    /**
     * @var int|null
     */
    private $storedFor;

    /**
     * @param LoggerInterface $logger
     * @param ResourceConnection $resource
     * @param EavConfig $eavConfig
     * @param MetadataPool $metadataPool
     */
    public function __construct(
        LoggerInterface $logger,
        ResourceConnection $resource,
        EavConfig $eavConfig,
        MetadataPool $metadataPool
    ) {
        $this->logger       = $logger;
        $this->resource     = $resource;
        $this->eavConfig    = $eavConfig;
        $this->metadataPool = $metadataPool;
    }

    /**
     * @param ImportValidator $subject
     * @param bool $result
     * @param string $attrCode
     * @param array $attrParams
     * @param array $rowData
     *
     * @return bool
     */
    public function afterIsAttributeValid(
        ImportValidator $subject,
        $result,
        $attrCode,
        array $attrParams,
        array $rowData
    ) {
        try {
            if (!$result || ($attrCode !== Data::ATTR_QTY && $attrCode !== Data::ATTR_TYPE)) {
                return $result;
            }
            if (isset($rowData['product_type']) && !empty($attrParams['apply_to'])
                && !in_array($rowData['product_type'], $attrParams['apply_to'])
            ) {
                return $result;
            }

            $empty    = $this->getEmptyConstant($subject);
            $messages = [];
            $qty      = $this->normalize($rowData[Data::ATTR_QTY] ?? null, $empty);
            $type     = $this->normalize($rowData[Data::ATTR_TYPE] ?? null, $empty);

            if ($attrCode === Data::ATTR_QTY && $qty !== '') {
                $messages = $this->getQtyErrors($qty);
            }
            $stored  = $this->getStored($subject, $rowData);
            $hasQty  = $this->resolve($rowData[Data::ATTR_QTY] ?? null, $empty, $stored[0]);
            $hasType = $this->resolve($rowData[Data::ATTR_TYPE] ?? null, $empty, $stored[1]);
            $pairMsg = (string) __('Net Content and Unit of Measure must be filled in together.');
            if ($hasQty !== $hasType && !in_array($pairMsg, array_map('strval', $subject->getMessages()), true)) {
                $messages[] = $pairMsg;
            }

            if ($messages) {
                $this->addMessages($subject, array_values(array_unique($messages)), $attrCode);

                return false;
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Mageplaza_UnitPrice Validator::afterIsAttributeValid: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        return $result;
    }

    /**
     * @param mixed $value
     * @param string $empty
     * @param bool $stored
     *
     * @return bool
     */
    private function resolve($value, $empty, $stored)
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return $stored;
        }

        return trim((string) $value) !== $empty;
    }

    /**
     * @param ImportValidator $subject
     * @param array $rowData
     *
     * @return bool[]
     */
    private function getStored(ImportValidator $subject, array $rowData)
    {
        $sku = isset($rowData['sku']) && is_scalar($rowData['sku']) ? strtolower(trim((string) $rowData['sku'])) : '';
        if ($sku === '') {
            return [false, false];
        }
        $context = Closure::bind(
            function () {
                return $this->context;
            },
            $subject,
            ImportValidator::class
        )();
        $id = $context ? spl_object_id($context) : 0;
        if ($this->stored === null || $this->storedFor !== $id) {
            $this->stored    = $this->loadStored();
            $this->storedFor = $id;
        }
        $flags = $this->stored[$sku] ?? '00';

        return [$flags[0] === '1', $flags[1] === '1'];
    }

    /**
     * @return array
     */
    private function loadStored()
    {
        $qtyAttr  = $this->eavConfig->getAttribute('catalog_product', Data::ATTR_QTY);
        $typeAttr = $this->eavConfig->getAttribute('catalog_product', Data::ATTR_TYPE);
        if (!$qtyAttr || !$qtyAttr->getId() || !$typeAttr || !$typeAttr->getId()) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $linkField  = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $select     = $connection->select()
            ->from(['e' => $this->resource->getTableName('catalog_product_entity')], [])
            ->joinLeft(
                ['q' => $qtyAttr->getBackendTable()],
                'q.' . $linkField . ' = e.' . $linkField
                . ' AND q.attribute_id = ' . (int) $qtyAttr->getId() . ' AND q.store_id = 0',
                []
            )
            ->joinLeft(
                ['t' => $typeAttr->getBackendTable()],
                't.' . $linkField . ' = e.' . $linkField
                . ' AND t.attribute_id = ' . (int) $typeAttr->getId() . ' AND t.store_id = 0',
                []
            )
            ->columns([
                'sku' => 'e.sku',
                'flags' => new Expression(
                    "CONCAT(IF(q.value IS NULL, '0', '1'), IF(t.value IS NULL, '0', '1'))"
                )
            ])
            ->where('q.value IS NOT NULL OR t.value IS NOT NULL');

        $stored = [];
        foreach ((array) $connection->fetchPairs($select) as $sku => $flags) {
            $stored[strtolower((string) $sku)] = (string) $flags;
        }

        return $stored;
    }

    /**
     * @param mixed $value
     * @param string $empty
     *
     * @return string
     */
    private function normalize($value, $empty)
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim((string) $value);

        return $value === $empty ? '' : $value;
    }

    /**
     * @param string $qty
     *
     * @return array
     */
    private function getQtyErrors($qty)
    {
        if (!preg_match('/^\d+(\.\d+)?$/', $qty) || (float) $qty <= 0) {
            return [(string) __('Net Content must be a number greater than 0.')];
        }
        if ((float) $qty >= self::LIMIT) {
            return [(string) __('Net Content must be less than 1000000.')];
        }
        if (preg_match('/^\d*\.(\d+)$/', $qty, $match) && strlen(rtrim($match[1], '0')) > self::MAX_DECIMALS) {
            return [(string) __('Net Content can have at most 4 decimal places.')];
        }

        return [];
    }

    /**
     * @param ImportValidator $subject
     * @param array $messages
     * @param string $attrCode
     *
     * @return void
     */
    private function addMessages(ImportValidator $subject, array $messages, $attrCode)
    {
        Closure::bind(
            function () use ($messages, $attrCode) {
                $this->_addMessages($messages);
                $this->setInvalidAttribute($attrCode);
            },
            $subject,
            ImportValidator::class
        )();
    }

    /**
     * @param ImportValidator $subject
     *
     * @return string
     */
    private function getEmptyConstant(ImportValidator $subject)
    {
        $constant = Closure::bind(
            function () {
                return $this->context ? $this->context->getEmptyAttributeValueConstant() : null;
            },
            $subject,
            ImportValidator::class
        )();

        return is_string($constant) && $constant !== '' ? $constant : Import::DEFAULT_EMPTY_ATTRIBUTE_VALUE_CONSTANT;
    }
}
