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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Quote\Model\Cart;

use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\TotalsInterface;
use Magento\Quote\Api\Data\TotalsItemExtensionFactory;
use Magento\Quote\Api\Data\TotalsItemExtensionInterface;
use Magento\Quote\Api\Data\TotalsItemInterface;
use Magento\Quote\Model\Cart\CartTotalRepository as TotalRepository;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Mageplaza\UnitPrice\Model\Calculator;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use Mageplaza\UnitPrice\Model\Formatter;
use Mageplaza\UnitPrice\Plugin\Quote\Model\Cart\CartTotalRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CartTotalRepositoryTest extends TestCase
{
    /**
     * @var CartRepositoryInterface|MockObject
     */
    private $quoteRepository;

    /**
     * @var Calculator|MockObject
     */
    private $calculator;

    /**
     * @var Formatter|MockObject
     */
    private $formatter;

    /**
     * @var TotalsItemExtensionFactory|MockObject
     */
    private $extensionFactory;

    /**
     * @var CartTotalRepository
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->quoteRepository = $this->createMock(CartRepositoryInterface::class);
        $this->calculator = $this->createMock(Calculator::class);
        $this->formatter = $this->createMock(Formatter::class);
        $this->extensionFactory = $this->createMock(TotalsItemExtensionFactory::class);
        $this->plugin = new CartTotalRepository(
            $this->quoteRepository,
            $this->calculator,
            $this->formatter,
            $this->extensionFactory,
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * @return object
     */
    private function extension()
    {
        $methods = '';
        $known = [];
        foreach ((new \ReflectionClass(TotalsItemExtensionInterface::class))->getMethods() as $method) {
            $known[] = $method->getName();
            $args = [];
            foreach ($method->getParameters() as $parameter) {
                $args[] = '$' . $parameter->getName() . ($parameter->isOptional() ? ' = null' : '');
            }
            $methods .= 'public function ' . $method->getName() . '(' . implode(', ', $args) . ') { return $this; }';
        }
        $methods = preg_replace('/public function (set|get)MpUnitPrice\([^)]*\) \{[^}]*\}/', '', $methods);
        $class = 'MpUnitPriceExtensionDouble' . str_replace('.', '', uniqid('', true));
        $file = tempnam(sys_get_temp_dir(), 'mpup');
        file_put_contents(
            $file,
            '<?php class ' . $class . ' implements \\' . TotalsItemExtensionInterface::class . ' {'
            . 'public $mpUnitPrice = false; public $calls = 0;'
            . $methods
            . 'public function setMpUnitPrice($v) { $this->mpUnitPrice = $v; $this->calls++; return $this; }'
            . 'public function getMpUnitPrice() { return $this->mpUnitPrice; }'
            . '}'
        );
        require $file;
        unlink($file);

        return new $class();
    }

    /**
     * @param int $itemId
     * @param mixed $extension
     * @return TotalsItemInterface|MockObject
     */
    private function totalsItem($itemId, $extension)
    {
        $totalsItem = $this->createMock(TotalsItemInterface::class);
        $totalsItem->method('getItemId')->willReturn($itemId);
        $totalsItem->method('getExtensionAttributes')->willReturn($extension);

        return $totalsItem;
    }

    public function testSetsAttributeOnExistingExtension()
    {
        $unit = new UnitPriceResult(8.0, null, 'incl', 1.0, 'kg', 'EUR');
        $quoteItem = $this->createMock(Item::class);
        $quote = $this->createMock(Quote::class);
        $quote->method('getItemById')->with(11)->willReturn($quoteItem);
        $this->quoteRepository->expects($this->once())->method('getActive')->with(42)->willReturn($quote);
        $this->calculator->method('calculateForQuoteItem')->with($quoteItem)->willReturn($unit);
        $this->formatter->method('format')->with($unit)->willReturn('€8.00 / 1 kg');

        $extension = $this->extension();
        $this->extensionFactory->expects($this->never())->method('create');
        $totalsItem = $this->totalsItem(11, $extension);
        $totalsItem->expects($this->once())->method('setExtensionAttributes')->with($extension);
        $result = $this->createMock(TotalsInterface::class);
        $result->method('getItems')->willReturn([$totalsItem]);

        $this->assertSame(
            $result,
            $this->plugin->afterGet($this->createMock(TotalRepository::class), $result, 42)
        );
        $this->assertSame('€8.00 / 1 kg', $extension->mpUnitPrice);
        $this->assertSame(1, $extension->calls);
    }

    public function testCreatesExtensionAndEmptyStringWhenNull()
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getItemById')->willReturn($this->createMock(Item::class));
        $this->quoteRepository->method('getActive')->willReturn($quote);
        $this->calculator->method('calculateForQuoteItem')->willReturn(null);

        $extension = $this->extension();
        $this->extensionFactory->expects($this->once())->method('create')->willReturn($extension);
        $totalsItem = $this->totalsItem(11, null);
        $totalsItem->expects($this->once())->method('setExtensionAttributes')->with($extension);
        $result = $this->createMock(TotalsInterface::class);
        $result->method('getItems')->willReturn([$totalsItem]);

        $this->plugin->afterGet($this->createMock(TotalRepository::class), $result, 42);
        $this->assertSame('', $extension->mpUnitPrice);
    }

    public function testNoItemsDoesNotLoadQuote()
    {
        $this->quoteRepository->expects($this->never())->method('getActive');
        $result = $this->createMock(TotalsInterface::class);
        $result->method('getItems')->willReturn([]);

        $this->assertSame(
            $result,
            $this->plugin->afterGet($this->createMock(TotalRepository::class), $result, 42)
        );
    }

    public function testQuoteLoadFailureKeepsResult()
    {
        $this->quoteRepository->method('getActive')->willThrowException(new \RuntimeException('gone'));
        $result = $this->createMock(TotalsInterface::class);
        $result->method('getItems')->willReturn([$this->createMock(TotalsItemInterface::class)]);

        $this->assertSame(
            $result,
            $this->plugin->afterGet($this->createMock(TotalRepository::class), $result, 42)
        );
    }
}
