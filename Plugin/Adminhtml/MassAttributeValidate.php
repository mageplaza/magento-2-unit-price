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

namespace Mageplaza\UnitPrice\Plugin\Adminhtml;

use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Validate as Subject;
use Mageplaza\UnitPrice\Helper\Data;

class MassAttributeValidate
{
    /**
     * @param Subject $subject
     * @return void
     */
    public function beforeExecute(Subject $subject)
    {
        $request = $subject->getRequest();
        $attributes = $request->getParam('attributes');
        if (!is_array($attributes) || !isset($attributes[Data::ATTR_QTY], $attributes[Data::ATTR_TYPE])) {
            return;
        }

        $request->setParams(
            ['attributes' => [Data::ATTR_TYPE => $attributes[Data::ATTR_TYPE]] + $attributes]
        );
    }
}
