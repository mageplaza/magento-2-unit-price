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

namespace Mageplaza\UnitPrice\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Pricing\Price\LowestPriceOptionsProviderInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Mageplaza\UnitPrice\Helper\Data;

class ChildResolver
{
    /**
     * @var array
     */
    private $map = [];

    /**
     * @var array childId => unit data
     */
    private $byChild = [];

    /**
     * @param LowestPriceOptionsProviderInterface $lowestPriceProvider
     * @param ResourceConnection $resource
     * @param MetadataPool $metadataPool
     * @param EavConfig $eavConfig
     * @param Unit $unit
     */
    public function __construct(
        private LowestPriceOptionsProviderInterface $lowestPriceProvider,
        private ResourceConnection $resource,
        private MetadataPool $metadataPool,
        private EavConfig $eavConfig,
        private Unit $unit
    ) {
    }

    /**
     * @param Product $product
     * @return Product|null
     */
    public function getLowestPriceChild($product)
    {
        $parentId = (int) $product->getId();
        if (!isset($this->map[$parentId])) {
            $this->preload([$parentId], (int) $product->getStoreId());
        }
        if (!$this->hasCompleteChild($parentId)) {
            return null;
        }
        $best = null;
        $bestPrice = null;
        /** @var Product $child */
        foreach ($this->lowestPriceProvider->getProducts($product) as $child) {
            $price = (float) $child->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            if ($best === null || $price < $bestPrice) {
                $best = $child;
                $bestPrice = $price;
            }
        }

        return $best;
    }

    /**
     * @param array $parentIds
     * @param int $storeId
     * @return void
     */
    public function preload($parentIds, $storeId)
    {
        $parentIds = array_values(array_unique(array_map('intval', (array) $parentIds)));
        $todo = array_values(array_filter($parentIds, function ($id) {
            return $id > 0 && !isset($this->map[$id]);
        }));
        if (!$todo) {
            return;
        }
        $this->load($todo);
        foreach ($todo as $id) {
            $this->map[$id] = $this->map[$id] ?? [];
        }
    }

    /**
     * @param int $parentId
     * @return bool
     */
    private function hasCompleteChild($parentId)
    {
        foreach ($this->map[$parentId] ?? [] as $data) {
            if ($data['enabled'] && $data['qty'] && $data['code']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int $childId
     * @return array|null ['qty' => ?float, 'code' => ?string, 'enabled' => bool]
     */
    public function getChildUnitData($childId)
    {
        return $this->byChild[(int) $childId] ?? null;
    }

    /**
     * @param array $selections
     * @return array|null
     */
    public function getBundleNetContent(array $selections)
    {
        if (!$selections) {
            return null;
        }
        $group = null;
        $items = [];
        foreach ($selections as $selection) {
            $qty = isset($selection['qty']) && is_numeric($selection['qty']) ? (float) $selection['qty'] : 0.0;
            $selQty = isset($selection['selection_qty']) && is_numeric($selection['selection_qty'])
                ? (float) $selection['selection_qty'] : 0.0;
            $code = isset($selection['unit']) && is_string($selection['unit']) ? $selection['unit'] : '';
            $itemGroup = $this->unit->getGroup($code);
            if ($qty <= 0 || $selQty <= 0 || $itemGroup === null) {
                return null;
            }
            if ($group !== null && $group !== $itemGroup) {
                return null;
            }
            $group = $itemGroup;
            $items[] = [$qty * $selQty, $code];
        }
        $smallest = $this->unit->getSmallestCode($group);
        $total = 0.0;
        foreach ($items as [$qty, $code]) {
            $converted = $this->unit->convert($qty, $code, $smallest);
            if ($converted === null) {
                return null;
            }
            $total += $converted;
        }

        return ['qty' => $total, 'unit' => $smallest];
    }

    /**
     * @param array $parentIds
     * @return void
     */
    private function load(array $parentIds)
    {
        $connection = $this->resource->getConnection();
        $link = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $qtyAttr = (int) $this->eavConfig->getAttribute(Product::ENTITY, Data::ATTR_QTY)->getId();
        $typeAttr = (int) $this->eavConfig->getAttribute(Product::ENTITY, Data::ATTR_TYPE)->getId();
        $enabledAttr = (int) $this->eavConfig->getAttribute(Product::ENTITY, Data::ATTR_ENABLED)->getId();
        $entity = $this->resource->getTableName('catalog_product_entity');
        $staging = $link !== 'entity_id'
            && $connection->tableColumnExists($entity, 'created_in')
            && $connection->tableColumnExists($entity, 'updated_in');
        $current = static function ($alias) {
            return ' AND ' . $alias . '.created_in <= UNIX_TIMESTAMP()'
                . ' AND ' . $alias . '.updated_in > UNIX_TIMESTAMP()';
        };

        $select = $connection->select()
            ->from(['sl' => $this->resource->getTableName('catalog_product_super_link')], ['product_id'])
            ->join(
                ['pe' => $entity],
                'pe.' . $link . ' = sl.parent_id' . ($staging ? $current('pe') : ''),
                ['parent_id' => 'entity_id']
            )
            ->join(
                ['ce' => $entity],
                'ce.entity_id = sl.product_id' . ($staging ? $current('ce') : ''),
                []
            )
            ->joinLeft(
                ['q' => $this->resource->getTableName('catalog_product_entity_decimal')],
                'q.' . $link . ' = ce.' . $link . ' AND q.store_id = 0 AND q.attribute_id = ' . $qtyAttr,
                ['qty' => 'value']
            )
            ->joinLeft(
                ['t' => $this->resource->getTableName('catalog_product_entity_int')],
                't.' . $link . ' = ce.' . $link . ' AND t.store_id = 0 AND t.attribute_id = ' . $typeAttr,
                ['type' => 'value']
            )
            ->joinLeft(
                ['e' => $this->resource->getTableName('catalog_product_entity_int')],
                'e.' . $link . ' = ce.' . $link . ' AND e.store_id = 0 AND e.attribute_id = ' . $enabledAttr,
                ['enabled' => 'value']
            )
            ->where('pe.entity_id IN (?)', $parentIds);

        foreach ($connection->fetchAll($select) as $row) {
            $data = [
                'qty'     => isset($row['qty']) && $row['qty'] !== null ? (float) $row['qty'] : null,
                'code'    => isset($row['type']) && $row['type'] !== null
                    ? $this->unit->getCodeByOptionId($row['type']) : null,
                'enabled' => !(isset($row['enabled']) && $row['enabled'] !== null && (int) $row['enabled'] === 0),
            ];
            $this->map[(int) $row['parent_id']][(int) $row['product_id']] = $data;
            $this->byChild[(int) $row['product_id']] = $data;
        }
    }
}
