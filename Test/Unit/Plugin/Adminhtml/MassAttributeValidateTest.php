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

namespace Mageplaza\UnitPrice\Test\Unit\Plugin\Adminhtml;

use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Validate as Subject;
use Magento\Framework\App\Request\Http;
use Mageplaza\UnitPrice\Plugin\Adminhtml\MassAttributeValidate;
use PHPUnit\Framework\TestCase;

class MassAttributeValidateTest extends TestCase
{
    /**
     * @param mixed $attributes
     * @param array|null $expected
     * @return void
     */
    private function execute($attributes, ?array $expected): void
    {
        $request = $this->createMock(Http::class);
        $request->method('getParam')->with('attributes')->willReturn($attributes);
        $request->expects($expected === null ? $this->never() : $this->once())
            ->method('setParams')
            ->with($this->identicalTo(['attributes' => $expected]));
        $subject = $this->createStub(Subject::class);
        $subject->method('getRequest')->willReturn($request);

        (new MassAttributeValidate())->beforeExecute($subject);
    }

    public function testUnitIsValidatedBeforeNetContent(): void
    {
        $this->execute(
            ['price' => '5', 'mp_unit_qty' => '250', 'mp_unit_type' => '1'],
            ['mp_unit_type' => '1', 'price' => '5', 'mp_unit_qty' => '250']
        );
    }

    public function testNetContentAloneIsLeftForTheBackendToReject(): void
    {
        $this->execute(['mp_unit_qty' => '250'], null);
    }

    public function testOtherAttributesUnchanged(): void
    {
        $this->execute(['price' => '5'], null);
    }

    public function testMissingAttributesUnchanged(): void
    {
        $this->execute(null, null);
    }
}
