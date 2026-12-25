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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\CatalogImportExport\Model\Import\Product;

use Magento\CatalogImportExport\Model\Import\Product;
use Magento\CatalogImportExport\Model\Import\Product\Validator as ImportValidator;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Mageplaza\UnitPrice\Plugin\CatalogImportExport\Model\Import\Product\Validator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ValidatorTest extends TestCase
{
    private const QTY_MSG  = 'Net Content must be a number greater than 0.';
    private const PAIR_MSG = 'Net Content and Unit of Measure must be filled in together.';

    /**
     * @return ImportValidator
     */
    private function createSubject()
    {
        return (new \ReflectionClass(ImportValidator::class))->newInstanceWithoutConstructor();
    }

    /**
     * @param array $stored
     *
     * @return Validator
     */
    private function createPlugin(array $stored = [])
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'joinLeft', 'columns', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturn($stored);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(7);
        $attribute->method('getBackendTable')->willReturn('catalog_product_entity_decimal');
        $eav = $this->createMock(EavConfig::class);
        $eav->method('getAttribute')->willReturn($attribute);

        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $pool = $this->createMock(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);

        return new Validator($this->createMock(LoggerInterface::class), $resource, $eav, $pool);
    }

    /**
     * @param array $row
     * @param string $attrCode
     * @param bool $coreResult
     * @param array $attrParams
     * @param ImportValidator|null $subject
     *
     * @return array
     */
    private function validate(
        array $row,
        $attrCode,
        $coreResult = true,
        array $attrParams = [],
        $subject = null,
        array $stored = []
    ) {
        $subject = $subject ?: $this->createSubject();
        $plugin  = $this->createPlugin($stored);
        $result  = $plugin->afterIsAttributeValid($subject, $coreResult, $attrCode, $attrParams, $row);

        return [$result, $subject->getMessages()];
    }

    /**
     * @return array
     */
    public static function qtyProvider()
    {
        return [
            'valid 500'            => ['500', 'g', true, null],
            'valid 500.0000'       => ['500.0000', 'g', true, null],
            'valid 0.5'            => ['0.5', 'kg', true, null],
            'valid 4 decimals'     => ['0.0001', 'g', true, null],
            'valid 5 dec trailing' => ['1.50000', 'g', true, null],
            'valid max'            => ['999999.9999', 'g', true, null],
            'zero'                 => ['0', 'g', false, self::QTY_MSG],
            'zero decimals'        => ['0.0000', 'g', false, self::QTY_MSG],
            'negative'             => ['-1', 'g', false, self::QTY_MSG],
            'text'                 => ['abc', 'g', false, self::QTY_MSG],
            'exponent'             => ['1e3', 'g', false, self::QTY_MSG],
            'comma'                => ['1,5', 'g', false, self::QTY_MSG],
            'five decimals'        => ['1.00001', 'g', false, 'Net Content can have at most 4 decimal places.'],
            'too big'              => ['1000000', 'g', false, 'Net Content must be less than 1000000.'],
            'qty without type'     => ['500', '', false, self::PAIR_MSG],
        ];
    }

    /**
     * @return void
     */
    public function testQtyColumn()
    {
        foreach (self::qtyProvider() as $name => [$qty, $type, $expected, $message]) {
            [$result, $messages] = $this->validate(['mp_unit_qty' => $qty, 'mp_unit_type' => $type], 'mp_unit_qty');

            $this->assertSame($expected, $result, (string) $name);
            $this->assertSame($message === null ? [] : [$message], array_map('strval', $messages), (string) $name);
        }
    }

    /**
     * @return void
     */
    public function testBothEmptyPasses()
    {
        [$result, $messages] = $this->validate(['mp_unit_qty' => '', 'mp_unit_type' => ''], 'mp_unit_qty');
        $this->assertTrue($result);
        $this->assertSame([], $messages);

        [$result, $messages] = $this->validate(['mp_unit_qty' => ' ', 'mp_unit_type' => ''], 'mp_unit_type');
        $this->assertTrue($result);
        $this->assertSame([], $messages);
    }

    /**
     * @return void
     */
    public function testTypeWithoutQtyFailsOnce()
    {
        $row = ['mp_unit_qty' => '', 'mp_unit_type' => 'g'];
        $subject = $this->createSubject();
        [$qtyResult] = $this->validate($row, 'mp_unit_qty', true, [], $subject);
        [$typeResult, $messages] = $this->validate($row, 'mp_unit_type', true, [], $subject);

        $this->assertFalse($qtyResult);
        $this->assertTrue($typeResult);
        $this->assertSame([self::PAIR_MSG], array_map('strval', $messages));
    }

    /**
     * @return void
     */
    public function testTypeColumnOnlyInFile()
    {
        [$result, $messages] = $this->validate(['mp_unit_type' => 'g'], 'mp_unit_type');
        $this->assertFalse($result);
        $this->assertSame([self::PAIR_MSG], array_map('strval', $messages));
    }

    /**
     * @return void
     */
    public function testQtyColumnOnlyInFile()
    {
        [$result, $messages] = $this->validate(['mp_unit_qty' => '5'], 'mp_unit_qty');
        $this->assertFalse($result);
        $this->assertSame([self::PAIR_MSG], array_map('strval', $messages));
    }

    /**
     * @return void
     */
    public function testColumnsLeftOutDoNotRunPlugin()
    {
        [$result, $messages] = $this->validate(['sku' => 'A'], 'sku');
        $this->assertTrue($result);
        $this->assertSame([], $messages);
    }

    /**
     * @return void
     */
    public function testCoreFailureIsKept()
    {
        [$result, $messages] = $this->validate(['mp_unit_qty' => 'x', 'mp_unit_type' => ''], 'mp_unit_qty', false);
        $this->assertFalse($result);
        $this->assertSame([], $messages);
    }

    /**
     * @return void
     */
    public function testApplyToSkipsOtherProductTypes()
    {
        [$result, $messages] = $this->validate(
            ['product_type' => 'virtual', 'mp_unit_qty' => '0', 'mp_unit_type' => ''],
            'mp_unit_qty',
            true,
            ['apply_to' => ['simple']]
        );
        $this->assertTrue($result);
        $this->assertSame([], $messages);
    }

    /**
     * @return void
     */
    public function testEmptyConstantMeansEmpty()
    {
        $subject = $this->createSubject();
        $context = $this->createMock(Product::class);
        $context->method('getEmptyAttributeValueConstant')->willReturn('__CLEAR__');
        $property = new \ReflectionProperty(ImportValidator::class, 'context');
        $property->setValue($subject, $context);

        [$result] = $this->validate(
            ['mp_unit_qty' => '__CLEAR__', 'mp_unit_type' => '__CLEAR__'],
            'mp_unit_qty',
            true,
            [],
            $subject
        );
        $this->assertTrue($result);

        [$result, $messages] = $this->validate(
            ['mp_unit_qty' => '__CLEAR__', 'mp_unit_type' => 'g'],
            'mp_unit_qty',
            true,
            [],
            $subject
        );
        $this->assertFalse($result);
        $this->assertSame([self::PAIR_MSG], array_map('strval', $messages));
    }

    /**
     * @return void
     */
    public function testInvalidAttributeIsSet()
    {
        $subject = $this->createSubject();
        $this->validate(['mp_unit_qty' => '0', 'mp_unit_type' => 'g'], 'mp_unit_qty', true, [], $subject);
        $this->assertSame('mp_unit_qty', $subject->getInvalidAttribute());
    }

    /**
     * @return array
     */
    public static function existingProvider()
    {
        return [
            'update qty only, unit stored'      => [['sku' => 'UP-A', 'mp_unit_qty' => '750'], '11', true],
            'update qty, blank type, stored'    => [
                ['sku' => 'UP-A', 'mp_unit_qty' => '750', 'mp_unit_type' => ''], '11', true
            ],
            'update unit only, qty stored'      => [['sku' => 'up-a', 'mp_unit_type' => 'kg'], '11', true],
            'update unit, blank qty, stored'    => [
                ['sku' => 'UP-A', 'mp_unit_qty' => '', 'mp_unit_type' => 'kg'], '11', true
            ],
            'set qty, no stored unit'           => [['sku' => 'UP-A', 'mp_unit_qty' => '750'], '00', false],
            'set qty, only qty stored'          => [['sku' => 'UP-A', 'mp_unit_qty' => '750'], '10', false],
            'set unit, no stored qty'           => [['sku' => 'UP-A', 'mp_unit_type' => 'kg'], '01', false],
            'set unit, stored nothing'          => [['sku' => 'UP-A', 'mp_unit_type' => 'kg'], '00', false],
            'clear qty, unit stays'             => [
                ['sku' => 'UP-A', 'mp_unit_qty' => '__EMPTY__VALUE__'], '11', false
            ],
            'clear qty, unit set in row'        => [
                ['sku' => 'UP-A', 'mp_unit_qty' => '__EMPTY__VALUE__', 'mp_unit_type' => 'g'], '11', false
            ],
            'clear unit, qty stays'             => [
                ['sku' => 'UP-A', 'mp_unit_type' => '__EMPTY__VALUE__'], '11', false
            ],
            'clear both'                        => [
                ['sku' => 'UP-A', 'mp_unit_qty' => '__EMPTY__VALUE__', 'mp_unit_type' => '__EMPTY__VALUE__'],
                '11',
                true
            ],
            'clear qty, set unit stored empty'  => [
                ['sku' => 'UP-A', 'mp_unit_qty' => '__EMPTY__VALUE__', 'mp_unit_type' => 'g'], '00', false
            ],
            'unrelated row, nothing in cells'   => [['sku' => 'UP-A', 'mp_unit_qty' => ''], '11', true],
        ];
    }

    /**
     * @return void
     */
    public function testExistingSku()
    {
        foreach (self::existingProvider() as $name => [$row, $flags, $expected]) {
            $stored  = ['up-a' => $flags];
            $subject = $this->createSubject();
            $plugin  = $this->createPlugin($stored);
            $result  = true;
            foreach (['mp_unit_qty', 'mp_unit_type'] as $attrCode) {
                if (array_key_exists($attrCode, $row)) {
                    $result = $plugin->afterIsAttributeValid($subject, true, $attrCode, [], $row) && $result;
                }
            }

            $this->assertSame($expected, $result, (string) $name);
            if (!$expected) {
                $this->assertSame([self::PAIR_MSG], array_map('strval', $subject->getMessages()), (string) $name);
            }
        }
    }

    /**
     * @return void
     */
    public function testNewSkuStillNeedsBoth()
    {
        [$result, $messages] = $this->validate(
            ['sku' => 'NEW', 'mp_unit_qty' => '750'],
            'mp_unit_qty',
            true,
            [],
            null,
            ['up-a' => '11']
        );
        $this->assertFalse($result);
        $this->assertSame([self::PAIR_MSG], array_map('strval', $messages));

        [$result] = $this->validate(
            ['sku' => 'NEW', 'mp_unit_qty' => '750', 'mp_unit_type' => 'g'],
            'mp_unit_qty',
            true,
            [],
            null,
            ['up-a' => '11']
        );
        $this->assertTrue($result);
    }

    /**
     * @return void
     */
    public function testStoredValuesAreReadOnce()
    {
        $connection = $this->createMock(AdapterInterface::class);
        $select = $this->createMock(Select::class);
        foreach (['from', 'joinLeft', 'columns', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection->method('select')->willReturn($select);
        $connection->expects($this->once())->method('fetchPairs')->willReturn(['up-a' => '11']);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(7);
        $eav = $this->createMock(EavConfig::class);
        $eav->method('getAttribute')->willReturn($attribute);
        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $pool = $this->createMock(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);
        $plugin  = new Validator($this->createMock(LoggerInterface::class), $resource, $eav, $pool);
        $subject = $this->createSubject();

        foreach (['UP-A', 'UP-B', 'UP-A'] as $sku) {
            $plugin->afterIsAttributeValid($subject, true, 'mp_unit_qty', [], ['sku' => $sku, 'mp_unit_qty' => '5']);
        }
    }

    /**
     * @return void
     */
    public function testCheckDataShapeUnitWithoutQtyOnlyTypeCall()
    {
        $subject = $this->createSubject();
        $plugin  = $this->createPlugin(['w2tmp-imp-15' => '00']);
        $row     = ['sku' => 'W2TMP-IMP-15', 'mp_unit_qty' => '', 'mp_unit_type' => 'kg'];

        $this->assertFalse($plugin->afterIsAttributeValid($subject, true, 'mp_unit_type', [], $row));
        $this->assertSame([self::PAIR_MSG], array_map('strval', $subject->getMessages()));
    }

    /**
     * @return void
     */
    public function testCheckDataShapeQtyWithoutUnitOnlyQtyCall()
    {
        $subject = $this->createSubject();
        $plugin  = $this->createPlugin();
        $row     = ['sku' => 'W2TMP-IMP-14', 'mp_unit_qty' => '500', 'mp_unit_type' => ''];

        $this->assertFalse($plugin->afterIsAttributeValid($subject, true, 'mp_unit_qty', [], $row));
        $this->assertSame([self::PAIR_MSG], array_map('strval', $subject->getMessages()));
    }

    /**
     * @return void
     */
    public function testPairMessageIsNotDuplicated()
    {
        $plugin = $this->createPlugin();
        $row    = ['sku' => 'X', 'mp_unit_qty' => '5', 'mp_unit_type' => ''];
        foreach ([['mp_unit_qty', 'mp_unit_type'], ['mp_unit_type', 'mp_unit_qty']] as $order) {
            $subject = $this->createSubject();
            foreach ($order as $attrCode) {
                $plugin->afterIsAttributeValid($subject, true, $attrCode, [], $row);
            }
            $this->assertSame([self::PAIR_MSG], array_map('strval', $subject->getMessages()));
        }
    }

    public function testThrowableKeepsCoreResultAndIsLogged()
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willThrowException(new \RuntimeException('db down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with(
            $this->stringStartsWith('Mageplaza_UnitPrice '),
            $this->callback(function ($context) {
                return $context['exception'] instanceof \RuntimeException;
            })
        );
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(7);
        $eav = $this->createMock(EavConfig::class);
        $eav->method('getAttribute')->willReturn($attribute);
        $plugin = new Validator($logger, $resource, $eav, $this->createMock(MetadataPool::class));
        $row = ['sku' => 'a', 'mp_unit_qty' => '5', 'mp_unit_type' => 'kg'];

        $this->assertTrue($plugin->afterIsAttributeValid($this->createSubject(), true, 'mp_unit_qty', [], $row));
    }
}
