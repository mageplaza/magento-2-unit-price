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

use Magento\Framework\Escaper;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Mageplaza\UnitPrice\Model\Data\UnitPriceResult;
use Mageplaza\UnitPrice\Model\Formatter;
use Mageplaza\UnitPrice\Model\Unit;
use PHPUnit\Framework\TestCase;

class FormatterTest extends TestCase
{
    /**
     * @var Formatter
     */
    private $formatter;

    protected function setUp(): void
    {
        $currency = $this->createMock(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            function ($amount, $container, $precision, $scope, $code) {
                $symbols = ['EUR' => '€', 'GBP' => '£'];

                return ($symbols[$code] ?? $code . ' ') . number_format($amount, $precision);
            }
        );
        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(function ($s) {
            return htmlspecialchars($s, ENT_QUOTES);
        });
        $this->formatter = new Formatter(
            $currency,
            new Unit(),
            $escaper
        );
    }

    public function testFormatSimple(): void
    {
        $r = new UnitPriceResult(8.0, null, 'incl', 1.0, 'kg', 'EUR');
        $this->assertSame('€8.00 / 1 kg', $this->formatter->format($r));
    }

    public function testFormatHundredGrams(): void
    {
        $r = new UnitPriceResult(0.7, null, 'excl', 100.0, 'g', 'GBP');
        $this->assertSame('£0.70 / 100 g', $this->formatter->format($r));
    }

    public function testFormatBoth(): void
    {
        $r = new UnitPriceResult(8.0, 6.72, 'both', 1.0, 'kg', 'EUR');
        $this->assertSame('€8.00 / 1 kg (Excl. Tax: €6.72)', $this->formatter->format($r));
    }

    public function testFormatSquareMeter(): void
    {
        $r = new UnitPriceResult(12.5, null, 'incl', 1.0, 'm2', 'EUR');
        $this->assertSame('€12.50 / 1 m²', $this->formatter->format($r));
    }

    public function testFormatFractionalQty(): void
    {
        $r = new UnitPriceResult(1.0, null, 'incl', 0.5, 'l', 'EUR');
        $this->assertSame('€1.00 / 0.5 l', $this->formatter->format($r));
    }

    public function testToHtml(): void
    {
        $r = new UnitPriceResult(8.0, null, 'incl', 1.0, 'kg', 'EUR');
        $this->assertSame(
            '<div class="mp-unit-price text-sm text-gray-600" data-role="mp-unit-price" data-product-id="42">€8.00 / 1 kg</div>',
            $this->formatter->toHtml($r, 42)
        );
    }

    public function testToHtmlNullResult(): void
    {
        $this->assertSame('', $this->formatter->toHtml(null, 42));
        $this->assertSame(
            '<div class="mp-unit-price text-sm text-gray-600" data-role="mp-unit-price" data-product-id="42"></div>',
            $this->formatter->toHtml(null, 42, true)
        );
    }

    public function testToHtmlEscapesText(): void
    {
        $r = new UnitPriceResult(1.0, null, 'incl', 1.0, '<b>"x"</b>', '<i>');
        $html = $this->formatter->toHtml($r, 1);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }

    public function testToInlineHtml(): void
    {
        $r = new UnitPriceResult(8.0, null, 'incl', 1.0, 'kg', 'EUR');
        $this->assertSame(
            '<span class="mp-unit-price text-sm text-gray-600" style="display:block" data-role="mp-unit-price" data-product-id="42">'
            . '€8.00 / 1 kg</span>',
            $this->formatter->toInlineHtml($r, 42)
        );
        $this->assertSame('', $this->formatter->toInlineHtml(null, 42));
    }

    public function testFormatSnapshot(): void
    {
        $json = '{"v":"8.00","x":null,"t":"incl","q":"1","u":"kg","c":"EUR"}';
        $this->assertSame('€8.00 / 1 kg', $this->formatter->formatSnapshot($json, 1));

        $both = '{"v":"8.00","x":"6.72","t":"both","q":"100","u":"g","c":"EUR"}';
        $this->assertSame('€8.00 / 100 g (Excl. Tax: €6.72)', $this->formatter->formatSnapshot($both, 1));
    }

    /**
     * @return array
     */
    public static function brokenProvider(): array
    {
        return [
            'empty'        => [''],
            'null'         => [null],
            'not json'     => ['{oops'],
            'scalar'       => ['5'],
            'list'         => ['[1,2]'],
            'missing keys' => ['{"v":"1.00"}'],
            'bad mode'     => ['{"v":"1","t":"zzz","q":"1","u":"kg","c":"EUR"}'],
            'non numeric'  => ['{"v":"abc","t":"incl","q":"1","u":"kg","c":"EUR"}'],
        ];
    }

    public function testBrokenSnapshotGivesEmptyString(): void
    {
        foreach (self::brokenProvider() as $name => [$json]) {
            $this->setUp();
            $this->assertSame('', $this->formatter->formatSnapshot($json, 1), (string) $name);
        }
    }

    public function testFormatThrowablePropagatesToBoundary(): void
    {
        $this->expectException(\Error::class);
        $this->formatter->format(null);
    }

    public function testToHtmlThrowablePropagatesToBoundary(): void
    {
        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtml')->willThrowException(new \RuntimeException('boom'));
        $formatter = new Formatter(
            $this->createMock(PriceCurrencyInterface::class),
            new Unit(),
            $escaper
        );
        $r = new UnitPriceResult(8.0, null, 'incl', 1.0, 'kg', 'EUR');
        $this->expectException(\RuntimeException::class);
        $formatter->toHtml($r, 5);
    }

    public function testFormatReturnsPlainTextNotEscaped(): void
    {
        $r = new UnitPriceResult(8.0, null, 'incl', 1.0, 'kg', '<b>');
        $this->assertStringContainsString('<b>', $this->formatter->format($r));
    }
}
