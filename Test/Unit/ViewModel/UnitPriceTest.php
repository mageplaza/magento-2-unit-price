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

namespace Mageplaza\UnitPrice\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\Escaper;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo\Item as CreditmemoItem;
use Magento\Sales\Model\Order\Invoice\Item as InvoiceItem;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\ChildResolver;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use Mageplaza\UnitPrice\Model\Formatter;
use Mageplaza\UnitPrice\Model\OrderSnapshot;
use Mageplaza\UnitPrice\ViewModel\UnitPrice;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UnitPriceTest extends TestCase
{
    private const SNAP = '{"v":"8.00","x":null,"t":"excl","q":"1","u":"kg","c":"EUR"}';

    /**
     * @var OrderSnapshot|MockObject
     */
    private $snapshot;

    /**
     * @var Formatter|MockObject
     */
    private $formatter;

    /**
     * @var Calculator|MockObject
     */
    private $calculator;

    /**
     * @var ChildResolver|MockObject
     */
    private $childResolver;

    /**
     * @var int
     */
    private $storeId = 1;

    /**
     * @var UnitPrice
     */
    private $viewModel;

    /**
     * @var \Mageplaza\UnitPrice\Helper\Data|\PHPUnit\Framework\MockObject\MockObject
     */
    private $helper;

    protected function setUp(): void
    {
        $this->helper = $this->createMock(\Mageplaza\UnitPrice\Helper\Data::class);
        $this->helper->method('isEnabled')->willReturnCallback(fn ($storeId) => (int) $storeId !== 99);
        $this->snapshot = $this->createMock(OrderSnapshot::class);
        $this->formatter = $this->createMock(Formatter::class);
        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(function ($s) {
            return htmlspecialchars($s, ENT_QUOTES);
        });
        $this->calculator = $this->createMock(Calculator::class);
        $this->childResolver = $this->createMock(ChildResolver::class);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturnCallback(fn () => $this->storeId);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $this->viewModel = new UnitPrice(
            $this->snapshot,
            $this->formatter,
            $escaper,
            $this->createMock(LoggerInterface::class),
            $this->helper,
            $this->calculator,
            $this->childResolver,
            $storeManager
        );
    }

    /**
     * @return OrderItem
     */
    private function orderItem()
    {
        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(3);
        $item = $this->getMockBuilder(OrderItem::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $item->setOrder($order);

        return $item;
    }

    public function testHiddenWhenModuleDisabledForOrderStore()
    {
        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(99);
        $item = $this->getMockBuilder(OrderItem::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $item->setOrder($order);
        $this->snapshot->method('readObject')->willReturn(json_decode(self::SNAP));
        $this->formatter->expects($this->never())->method('formatSnapshot');

        $this->assertSame('', $this->viewModel->getOrderItemHtml($item));
    }

    public function testOrderItemHtml()
    {
        $item = $this->orderItem();
        $this->snapshot->method('readObject')->with($item)->willReturn(json_decode(self::SNAP));
        $this->formatter->expects($this->once())->method('formatSnapshot')
            ->with(json_encode(json_decode(self::SNAP)), 3)
            ->willReturn('€8.00 / 1 kg');

        $this->assertSame(
            '<span class="mp-unit-price text-sm text-gray-600">€8.00 / 1 kg</span>',
            $this->viewModel->getOrderItemHtml($item)
        );
    }

    public function testOutputIsEscaped()
    {
        $item = $this->orderItem();
        $this->snapshot->method('readObject')->willReturn(json_decode(self::SNAP));
        $this->formatter->method('formatSnapshot')->willReturn('<b>x</b>');

        $this->assertSame(
            '<span class="mp-unit-price text-sm text-gray-600">&lt;b&gt;x&lt;/b&gt;</span>',
            $this->viewModel->getOrderItemHtml($item)
        );
    }

    public function testInvoiceAndCreditmemoItemsUseOrderItem()
    {
        $orderItem = $this->orderItem();
        $this->snapshot->expects($this->exactly(2))->method('readObject')->with($orderItem)
            ->willReturn(json_decode(self::SNAP));
        $this->formatter->method('formatSnapshot')->willReturn('€8.00 / 1 kg');
        $invoiceItem = $this->createMock(InvoiceItem::class);
        $invoiceItem->method('getOrderItem')->willReturn($orderItem);
        $memoItem = $this->createMock(CreditmemoItem::class);
        $memoItem->method('getOrderItem')->willReturn($orderItem);

        $this->assertNotSame('', $this->viewModel->getOrderItemHtml($invoiceItem));
        $this->assertNotSame('', $this->viewModel->getOrderItemHtml($memoItem));
    }

    public function testEmptyWhenNoSnapshotOrNoItem()
    {
        $this->snapshot->method('readObject')->willReturn(null);

        $this->assertSame('', $this->viewModel->getOrderItemHtml($this->orderItem()));
        $this->assertSame('', $this->viewModel->getOrderItemHtml(null));
    }

    public function testEmptyWhenFormatterReturnsEmpty()
    {
        $this->snapshot->method('readObject')->willReturn(json_decode(self::SNAP));
        $this->formatter->method('formatSnapshot')->willReturn('');

        $this->assertSame('', $this->viewModel->getOrderItemHtml($this->orderItem()));
    }

    public function testEmptyOnException()
    {
        $this->snapshot->method('readObject')->willThrowException(new \RuntimeException('boom'));

        $this->assertSame('', $this->viewModel->getOrderItemHtml($this->orderItem()));
    }

    /**
     * @param string $type
     * @param int $id
     * @return Product|MockObject
     */
    private function product($type, $id)
    {
        $product = $this->createMock(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getId')->willReturn($id);

        return $product;
    }

    public function testProductHtmlForSimple()
    {
        $product = $this->product('simple', 2053);
        $result = $this->createMock(UnitPriceResult::class);
        $this->calculator->expects($this->once())->method('calculateForProduct')->with($product, 1)
            ->willReturn($result);
        $this->formatter->expects($this->once())->method('toHtml')->with($result, 2053)->willReturn('<div>x</div>');

        $this->assertSame('<div>x</div>', $this->viewModel->getProductHtml($product));
    }

    public function testProductHtmlSkipsConfigurableAndBundle()
    {
        foreach (self::skippedTypes() as $name => [$type]) {
            $this->setUp();
            $this->calculator->expects($this->never())->method('calculateForProduct');

            $this->assertSame('', $this->viewModel->getProductHtml($this->product($type, 5)), (string) $name);
        }
    }

    /**
     * @return array
     */
    public static function skippedTypes()
    {
        return [['configurable'], ['bundle']];
    }

    public function testProductHtmlEmptyWhenDisabledOrNoProductOrError()
    {
        $this->assertSame('', $this->viewModel->getProductHtml(null));

        $this->storeId = 99;
        $this->calculator->expects($this->never())->method('calculateForProduct');
        $this->assertSame('', $this->viewModel->getProductHtml($this->product('simple', 1)));
    }

    public function testProductHtmlEmptyOnException()
    {
        $this->calculator->method('calculateForProduct')->willThrowException(new \RuntimeException('boom'));

        $this->assertSame('', $this->viewModel->getProductHtml($this->product('simple', 1)));
    }

    /**
     * @param int $id
     * @param float $price
     * @return Product|MockObject
     */
    private function child($id, $price)
    {
        $child = $this->product('simple', $id);
        $amount = new class ($price) {
            public function __construct(private float $price)
            {
            }

            public function getValue()
            {
                return $this->price;
            }
        };
        $priceModel = new class ($amount) {
            public function __construct(private object $amount)
            {
            }

            public function getAmount()
            {
                return $this->amount;
            }
        };
        $priceInfo = new class ($priceModel) {
            public function __construct(private object $price)
            {
            }

            public function getPrice($code)
            {
                return $code === 'final_price' ? $this->price : null;
            }
        };
        $child->method('getPriceInfo')->willReturn($priceInfo);

        return $child;
    }

    public function testConfigurableData()
    {
        $parent = $this->product('configurable', 2080);
        $c1 = $this->child(2071, 3.0);
        $c2 = $this->child(2072, 5.0);
        $type = new class ([$c1, $c2]) {
            public function __construct(private array $children)
            {
            }

            public function getUsedProducts($product)
            {
                return $this->children;
            }
        };
        $parent->method('getTypeInstance')->willReturn($type);
        $this->childResolver->expects($this->once())->method('preload')->with([2080], 1);
        $this->childResolver->method('getChildUnitData')->willReturn(null);
        $results = [
            2071 => $this->createMock(UnitPriceResult::class),
            2072 => null,
            2080 => $this->createMock(UnitPriceResult::class),
        ];
        $this->calculator->method('calculateForProduct')->willReturnCallback(
            fn ($product) => $results[$product->getId()]
        );
        $this->formatter->method('format')->willReturnCallback(
            fn ($result) => $result === $results[2071] ? '€12.00 / 1 kg' : '€7.00 / 1 kg'
        );

        $this->assertSame(
            [
                'texts' => ['2071' => '€12.00 / 1 kg', '2072' => '', 'default' => '€7.00 / 1 kg'],
                'prices' => ['2071' => 3.0, '2072' => 5.0],
            ],
            $this->viewModel->getConfigurableData($parent)
        );
    }

    public function testConfigurableDataEmptyForOtherTypeDisabledOrError()
    {
        $this->assertSame([], $this->viewModel->getConfigurableData(null));
        $this->assertSame([], $this->viewModel->getConfigurableData($this->product('simple', 1)));

        $parent = $this->product('configurable', 2080);
        $parent->method('getTypeInstance')->willThrowException(new \RuntimeException('boom'));
        $this->assertSame([], $this->viewModel->getConfigurableData($parent));

        $this->storeId = 99;
        $this->assertSame([], $this->viewModel->getConfigurableData($this->product('configurable', 3)));
    }
}
