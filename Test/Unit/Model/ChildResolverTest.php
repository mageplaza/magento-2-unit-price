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

namespace Mageplaza\UnitPrice\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Pricing\Price\LowestPriceOptionsProviderInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceInfo\Base as PriceInfo;
use Mageplaza\UnitPrice\Model\ChildResolver;
use Mageplaza\UnitPrice\Model\Unit;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ChildResolverTest extends TestCase
{
    /**
     * @var LowestPriceOptionsProviderInterface|MockObject
     */
    private $provider;

    /**
     * @var AdapterInterface|MockObject
     */
    private $connection;

    /**
     * @var ChildResolver
     */
    private $resolver;

    /**
     * @var array
     */
    private $rows = [];

    /**
     * @var array arguments of every join() call
     */
    private $joins = [];

    /**
     * @var string
     */
    private $linkField = 'entity_id';

    /**
     * @var bool
     */
    private $stagingColumns = false;

    protected function setUp(): void
    {
        $this->provider = $this->createStub(LowestPriceOptionsProviderInterface::class);
        $select = $this->createStub(Select::class);
        foreach (['from', 'joinLeft', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('join')->willReturnCallback(function (...$args) use ($select) {
            $this->joins[] = $args;

            return $select;
        });
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('tableColumnExists')->willReturnCallback(function () {
            return $this->stagingColumns;
        });
        $this->connection->method('fetchAll')->willReturnCallback(function () {
            return $this->rows;
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $metadata = $this->createStub(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturnCallback(function () {
            return $this->linkField;
        });
        $pool = $this->createStub(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);

        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(77);
        $eav = $this->createStub(EavConfig::class);
        $eav->method('getAttribute')->willReturn($attribute);

        $this->resolver = new ChildResolver(
            $this->provider,
            $resource,
            $pool,
            $eav,
            new Unit()
        );
    }

    /**
     * @return array
     */
    public static function bundleProvider(): array
    {
        return [
            'same group, qty applied'   => [
                [
                    ['qty' => 250, 'unit' => 'g', 'selection_qty' => 2],
                    ['qty' => 0.5, 'unit' => 'kg', 'selection_qty' => 1],
                ],
                ['qty' => 1000.0, 'unit' => 'g'],
            ],
            'volume'                    => [
                [['qty' => 1, 'unit' => 'l', 'selection_qty' => 1], ['qty' => 500, 'unit' => 'ml', 'selection_qty' => 1]],
                ['qty' => 1500.0, 'unit' => 'ml'],
            ],
            'pieces'                    => [
                [['qty' => 6, 'unit' => 'piece', 'selection_qty' => 2]],
                ['qty' => 12.0, 'unit' => 'piece'],
            ],
            'different groups'          => [
                [['qty' => 1, 'unit' => 'kg', 'selection_qty' => 1], ['qty' => 1, 'unit' => 'l', 'selection_qty' => 1]],
                null,
            ],
            'missing qty'               => [
                [['qty' => 1, 'unit' => 'kg', 'selection_qty' => 1], ['unit' => 'kg', 'selection_qty' => 1]],
                null,
            ],
            'missing unit'              => [[['qty' => 1, 'selection_qty' => 1]], null],
            'unknown unit'              => [[['qty' => 1, 'unit' => 'zz', 'selection_qty' => 1]], null],
            'zero qty'                  => [[['qty' => 0, 'unit' => 'g', 'selection_qty' => 1]], null],
            'missing selection qty'     => [[['qty' => 5, 'unit' => 'g']], null],
            'empty'                     => [[], null],
        ];
    }

    public function testGetBundleNetContent(): void
    {
        foreach (self::bundleProvider() as $name => [$selections, $expected]) {
            $this->setUp();
            $result = $this->resolver->getBundleNetContent($selections);
            if ($expected === null) {
                $this->assertNull($result, (string) $name);
            } else {
                $this->assertSame($expected['unit'], $result['unit'], (string) $name);
                $this->assertEqualsWithDelta($expected['qty'], $result['qty'], 1e-9, (string) $name);
            }
        }
    }

    public function testPreloadFillsChildDataWithEnabledDefault(): void
    {
        $this->rows = [
            ['parent_id' => 10, 'product_id' => 11, 'qty' => '500.0000', 'type' => '1', 'enabled' => '1'],
            ['parent_id' => 10, 'product_id' => 12, 'qty' => '1.0000', 'type' => '2', 'enabled' => '0'],
            ['parent_id' => 10, 'product_id' => 13, 'qty' => null, 'type' => null, 'enabled' => null],
        ];
        $this->resolver->preload([10], 1);

        $this->assertSame(['qty' => 500.0, 'code' => 'g', 'enabled' => true], $this->resolver->getChildUnitData(11));
        $this->assertFalse($this->resolver->getChildUnitData(12)['enabled']);
        // no value row at all: enabled (only 0 hides), data incomplete
        $this->assertSame(['qty' => null, 'code' => null, 'enabled' => true], $this->resolver->getChildUnitData(13));
        $this->assertNull($this->resolver->getChildUnitData(99));
    }

    public function testPreloadRunsOneQueryAndSkipsKnownParents(): void
    {
        $this->connection->expects($this->once())->method('fetchAll');
        $this->resolver->preload([10, 20, 10], 1);
        $this->resolver->preload([10, 20], 1);
    }

    public function testLowestPriceChildPicksCheapestAndPreloadsLazily(): void
    {
        $this->rows = [['parent_id' => 10, 'product_id' => 11, 'qty' => '500.0000', 'type' => '1', 'enabled' => '1']];
        $this->connection->expects($this->once())->method('fetchAll')->willReturnCallback(function () {
            return $this->rows;
        });
        $parent = $this->createStub(Product::class);
        $parent->method('getId')->willReturn(10);
        $parent->method('getStoreId')->willReturn(1);
        $dear = $this->childWithPrice(11, 9.0);
        $cheap = $this->childWithPrice(12, 4.5);
        $this->provider->method('getProducts')->willReturn([$dear, $cheap]);

        $this->assertSame($cheap, $this->resolver->getLowestPriceChild($parent));
        // second call: parent already preloaded
        $this->assertSame($cheap, $this->resolver->getLowestPriceChild($parent));
    }

    public function testCommunityQueryHasNoVersionRestriction(): void
    {
        $this->resolver->preload([10], 1);
        $this->assertCount(2, $this->joins);
        $this->assertSame('pe.entity_id = sl.parent_id', $this->joins[0][1]);
        $this->assertSame('ce.entity_id = sl.product_id', $this->joins[1][1]);
    }

    public function testRowIdWithoutVersionColumnsHasNoVersionRestriction(): void
    {
        $this->linkField = 'row_id';
        $this->resolver->preload([10], 1);
        $this->assertSame('pe.row_id = sl.parent_id', $this->joins[0][1]);
        $this->assertSame('ce.entity_id = sl.product_id', $this->joins[1][1]);
    }

    public function testStagingQueryRestrictsParentAndChildToCurrentVersion(): void
    {
        $this->linkField = 'row_id';
        $this->stagingColumns = true;
        $this->resolver->preload([10], 1);
        $this->assertSame(
            'pe.row_id = sl.parent_id AND pe.created_in <= UNIX_TIMESTAMP() AND pe.updated_in > UNIX_TIMESTAMP()',
            $this->joins[0][1]
        );
        $this->assertSame(
            'ce.entity_id = sl.product_id AND ce.created_in <= UNIX_TIMESTAMP() AND ce.updated_in > UNIX_TIMESTAMP()',
            $this->joins[1][1]
        );
    }

    public function testFailedPreloadPropagatesAndIsNotMarkedLoaded(): void
    {
        $calls = 0;
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willThrowException(new \RuntimeException('db down'));
        $connection->method('fetchAll')->willReturnCallback(function () use (&$calls) {
            $calls++;

            return [];
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $metadata = $this->createStub(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $pool = $this->createStub(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);
        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(77);
        $eav = $this->createStub(EavConfig::class);
        $eav->method('getAttribute')->willReturn($attribute);
        $resolver = new ChildResolver(
            $this->provider,
            $resource,
            $pool,
            $eav,
            new Unit()
        );
        $r = new \ReflectionProperty(ChildResolver::class, 'map');
        try {
            $resolver->preload([10], 1);
            $this->fail('Exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('db down', $e->getMessage());
        }
        $this->assertArrayNotHasKey(10, $r->getValue($resolver));
    }

    public function testLowestPriceChildThrowablePropagatesToBoundary(): void
    {
        $this->expectException(\Error::class);
        $this->resolver->getLowestPriceChild(null);
    }

    public function testLowestPriceChildSkipsLookupWhenNoChildHasUnitData(): void
    {
        $this->rows = [
            ['parent_id' => 10, 'product_id' => 11, 'qty' => null, 'type' => null, 'enabled' => null],
            ['parent_id' => 10, 'product_id' => 12, 'qty' => '500.0000', 'type' => '1', 'enabled' => '0'],
            ['parent_id' => 10, 'product_id' => 13, 'qty' => '500.0000', 'type' => null, 'enabled' => '1'],
        ];
        $parent = $this->createStub(Product::class);
        $parent->method('getId')->willReturn(10);
        $parent->method('getStoreId')->willReturn(1);
        $called = false;
        $this->provider->method('getProducts')->willReturnCallback(function () use (&$called) {
            $called = true;

            return [];
        });

        $this->assertNull($this->resolver->getLowestPriceChild($parent));
        $this->assertFalse($called);
    }

    public function testLowestPriceChildNullWithoutChildren(): void
    {
        $parent = $this->createStub(Product::class);
        $parent->method('getId')->willReturn(10);
        $this->provider->method('getProducts')->willReturn([]);

        $this->assertNull($this->resolver->getLowestPriceChild($parent));
    }

    /**
     * @param int $id
     * @param float $price
     * @return Product
     */
    private function childWithPrice($id, $price)
    {
        $amount = $this->createStub(AmountInterface::class);
        $amount->method('getValue')->willReturn($price);
        $priceObj = $this->createStub(PriceInterface::class);
        $priceObj->method('getAmount')->willReturn($amount);
        $info = $this->createStub(PriceInfo::class);
        $info->method('getPrice')->willReturn($priceObj);
        $child = $this->createStub(Product::class);
        $child->method('getId')->willReturn($id);
        $child->method('getPriceInfo')->willReturn($info);

        return $child;
    }
}
