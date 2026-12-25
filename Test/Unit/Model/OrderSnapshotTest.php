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

use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item as OrderItem;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use Mageplaza\UnitPrice\Model\OrderSnapshot;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class OrderSnapshotTest extends TestCase
{
    /**
     * @var Calculator|MockObject
     */
    private $calculator;

    /**
     * @var OrderSnapshot
     */
    private $snapshot;

    protected function setUp(): void
    {
        $this->calculator = $this->createMock(Calculator::class);
        $this->snapshot = new OrderSnapshot($this->calculator);
    }

    /**
     * @return UnitPriceResult
     */
    private function makeResult()
    {
        return new UnitPriceResult(8.0, null, UnitPriceResult::TAX_EXCL, 1.0, 'kg', 'EUR');
    }

    /**
     * @param int $quoteItemId
     * @param string|null $additional
     * @param mixed $parent
     * @return OrderItem
     */
    private function orderItem($quoteItemId, $additional, $parent = null)
    {
        $item = $this->getMockBuilder(OrderItem::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $item->setData(['quote_item_id' => $quoteItemId, 'additional_data' => $additional]);
        if ($parent) {
            $item->setParentItem($parent);
        }

        return $item;
    }

    /**
     * @param int $id
     * @return QuoteItem|MockObject
     */
    private function quoteItem($id)
    {
        $item = $this->createMock(QuoteItem::class);
        $item->method('getId')->willReturn($id);

        return $item;
    }

    /**
     * @param array $quoteItems
     * @param array $orderItems
     * @return array
     */
    private function quoteAndOrder(array $quoteItems, array $orderItems)
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getAllItems')->willReturn($quoteItems);
        $order = $this->createMock(Order::class);
        $order->method('getAllItems')->willReturn($orderItems);

        return [$quote, $order];
    }

    public function testCaptureWritesSnapshotIntoEmptyAdditionalData()
    {
        $item = $this->orderItem(5, null);
        [$quote, $order] = $this->quoteAndOrder([$this->quoteItem(5)], [$item]);
        $this->calculator->method('calculateForQuoteItem')->willReturn($this->makeResult());

        $this->snapshot->capture($quote, $order);

        $this->assertSame(
            '{"mp_unit_price":{"v":"8.00","x":null,"t":"excl","q":"1","u":"kg","c":"EUR"}}',
            $item->getAdditionalData()
        );
    }

    public function testCaptureMergesIntoExistingJsonObject()
    {
        $item = $this->orderItem(5, '{"other":"keep"}');
        [$quote, $order] = $this->quoteAndOrder([$this->quoteItem(5)], [$item]);
        $this->calculator->method('calculateForQuoteItem')->willReturn($this->makeResult());

        $this->snapshot->capture($quote, $order);

        $data = json_decode($item->getAdditionalData(), true);
        $this->assertSame('keep', $data['other']);
        $this->assertSame('8.00', $data['mp_unit_price']['v']);
    }

    public function testCaptureSkipsNonJsonObject()
    {
        foreach (self::nonObjectProvider() as $name => [$raw]) {
            $this->setUp();
            $item = $this->orderItem(5, $raw);
            [$quote, $order] = $this->quoteAndOrder([$this->quoteItem(5)], [$item]);
            $this->calculator->method('calculateForQuoteItem')->willReturn($this->makeResult());

            $this->snapshot->capture($quote, $order);

            $this->assertSame($raw, $item->getAdditionalData(), (string) $name);
        }
    }

    /**
     * @return array
     */
    public static function nonObjectProvider()
    {
        return [
            'plain string' => ['hello'],
            'serialized' => ['a:1:{s:1:"a";i:1;}'],
            'list' => ['[1,2]'],
            'scalar' => ['12'],
            'null literal' => ['null'],
            'broken' => ['{"a":'],
        ];
    }

    public function testCaptureSkipsChildAndUnmatchedItems()
    {
        $parent = $this->orderItem(5, null);
        $child = $this->orderItem(6, null, $parent);
        $orphan = $this->orderItem(99, null);
        [$quote, $order] = $this->quoteAndOrder(
            [$this->quoteItem(5), $this->quoteItem(6)],
            [$child, $orphan]
        );
        $this->calculator->expects($this->never())->method('calculateForQuoteItem');

        $this->snapshot->capture($quote, $order);

        $this->assertNull($child->getAdditionalData());
        $this->assertNull($orphan->getAdditionalData());
    }

    public function testCaptureNoKeyWhenCalculatorReturnsNull()
    {
        $item = $this->orderItem(5, null);
        [$quote, $order] = $this->quoteAndOrder([$this->quoteItem(5)], [$item]);
        $this->calculator->method('calculateForQuoteItem')->willReturn(null);

        $this->snapshot->capture($quote, $order);

        $this->assertNull($item->getAdditionalData());
    }

    public function testCaptureItemFailurePropagatesToBoundary()
    {
        $first = $this->orderItem(5, null);
        $second = $this->orderItem(6, null);
        [$quote, $order] = $this->quoteAndOrder([$this->quoteItem(5), $this->quoteItem(6)], [$first, $second]);
        $calls = 0;
        $this->calculator->method('calculateForQuoteItem')->willReturnCallback(
            function () use (&$calls) {
                if ($calls++ === 0) {
                    throw new \RuntimeException('boom');
                }

                return $this->makeResult();
            }
        );

        $this->expectException(\RuntimeException::class);
        $this->snapshot->capture($quote, $order);
    }

    public function testCaptureOutsideItemLoopPropagatesToBoundary()
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getAllItems')->willThrowException(new \RuntimeException('boom'));
        $order = $this->createMock(Order::class);

        $this->expectException(\RuntimeException::class);
        $this->snapshot->capture($quote, $order);
    }

    public function testReadReturnsResult()
    {
        $item = $this->orderItem(
            5,
            '{"x":1,"mp_unit_price":{"v":"8.00","x":null,"t":"excl","q":"1","u":"kg","c":"EUR"}}'
        );

        $result = $this->snapshot->read($item);

        $this->assertInstanceOf(UnitPriceResult::class, $result);
        $this->assertSame(8.0, $result->getValue());
        $this->assertSame('kg', $result->getRefUnit());
    }

    public function testReadReturnsNullWhenMissingOrBroken()
    {
        foreach (self::unreadableProvider() as $name => [$raw]) {
            $this->setUp();
            $this->assertNull($this->snapshot->read($this->orderItem(5, $raw)), (string) $name);
        }
    }

    /**
     * @return array
     */
    public static function unreadableProvider()
    {
        return [
            'null' => [null],
            'empty' => [''],
            'no key' => ['{"other":1}'],
            'not json' => ['abc'],
            'key scalar' => ['{"mp_unit_price":"x"}'],
            'bad unit' => ['{"mp_unit_price":{"v":"1","t":"excl","q":"1","u":"zz","c":"EUR"}}'],
        ];
    }
}
