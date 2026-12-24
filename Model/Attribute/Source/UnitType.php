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

namespace Mageplaza\UnitPrice\Model\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Mageplaza\UnitPrice\Model\Unit;

class UnitType extends AbstractSource
{
    /**
     * @param bool $withEmpty
     * @param bool $defaultValues
     *
     * @return array
     */
    public function getAllOptions($withEmpty = true, $defaultValues = false)
    {
        if ($this->_options === null) {
            $this->_options = [];
            foreach (array_keys(Unit::OPTIONS) as $id) {
                $this->_options[] = ['value' => $id, 'label' => $this->getLabel($id)];
            }
        }
        if ($withEmpty) {
            return array_merge([['value' => '', 'label' => ' ']], $this->_options);
        }

        return $this->_options;
    }

    /**
     * @param int $id
     *
     * @return \Magento\Framework\Phrase
     */
    private function getLabel($id)
    {
        switch (Unit::OPTIONS[$id]) {
            case 'g':
                return __('g');
            case 'kg':
                return __('kg');
            case 'ml':
                return __('ml');
            case 'l':
                return __('l');
            case 'm':
                return __('m');
            case 'm2':
                return __('m²');
            default:
                return __('piece');
        }
    }
}
