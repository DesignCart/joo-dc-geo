<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Content.dc_geo
 *
 * @author      Paweł Nosko
 * @copyright   Copyright (C) Design Cart. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Content\Dcgeo\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\Plugin\Content\Dcgeo\Helper\SectionTitles;

/**
 * One text input per content language for the quick-answer heading.
 */
final class LanguagetitlesField extends FormField
{
    protected $type = 'Languagetitles';

    protected function getInput()
    {
        $stored = SectionTitles::normalise($this->value);
        $html   = '<div class="dc-geo-languages">';

        foreach (SectionTitles::languages() as $code => $label) {
            $value = $stored[$code] ?? '';

            if ($value === '') {
                $value = SectionTitles::fallback($code);
            }

            $id = $this->id . '_' . preg_replace('/[^A-Za-z0-9_-]/', '', $code);

            $html .= '<div class="mb-3">'
                . '<label class="form-label" for="' . $this->escape($id) . '">' . $this->escape($label . ' (' . $code . ')') . '</label>'
                . '<input type="text" class="form-control" id="' . $this->escape($id) . '" name="'
                . $this->escape($this->name . '[' . $code . ']') . '" value="' . $this->escape($value) . '" autocomplete="off">'
                . '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
