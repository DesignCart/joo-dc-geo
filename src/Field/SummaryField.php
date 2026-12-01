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

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\TextareaField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

/**
 * Article summary with a button that asks the configured model to fill it.
 */
final class SummaryField extends TextareaField
{
    protected $type = 'Summary';

    protected function getInput()
    {
        $this->attachScript();

        $hasSummary = trim((string) $this->value) !== '';
        $generate   = Text::_('PLG_CONTENT_DC_GEO_GENERATE');
        $regenerate = Text::_('PLG_CONTENT_DC_GEO_REGENERATE');
        $label      = $hasSummary ? $regenerate : $generate;
        $statusId   = $this->id . '_status';

        return parent::getInput()
            . '<div class="dc-geo-actions">'
            . '<button type="button" class="btn btn-primary dc-geo-generate mt-3" data-target="'
            . $this->escape($this->id) . '" data-status="' . $this->escape($statusId) . '">'
            . $this->escape($label)
            . '</button>'
            . '<div id="' . $this->escape($statusId) . '" class="dc-geo-status form-text" role="status" aria-live="polite"></div>'
            . '</div>';
    }

    private function attachScript(): void
    {
        $app      = Factory::getApplication();
        $document = $app->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $wa = $document->getWebAssetManager();

        if (!$this->useAdminScript($wa)) {
            $document->addScript(
                Uri::root(true) . '/media/plg_content_dc_geo/js/admin.js?v=1.1.1',
                [],
                ['defer' => true]
            );
        }

        $document->addScriptOptions('plg_content_dc_geo', [
            'url'    => Route::_('index.php?option=com_ajax&plugin=dc_geo&group=content&format=json', false),
            'token'  => Session::getFormToken(),
            'editor' => 'jform_articletext',
            'text'   => [
                'generate'   => Text::_('PLG_CONTENT_DC_GEO_GENERATE'),
                'regenerate' => Text::_('PLG_CONTENT_DC_GEO_REGENERATE'),
                'working'    => Text::_('PLG_CONTENT_DC_GEO_WORKING'),
                'empty'      => Text::_('PLG_CONTENT_DC_GEO_EMPTY_ARTICLE'),
                'savedHint'  => Text::_('PLG_CONTENT_DC_GEO_SAVE_HINT'),
                'failed'     => Text::_('PLG_CONTENT_DC_GEO_REQUEST_FAILED'),
            ],
        ]);
    }

    private function useAdminScript($wa): bool
    {
        try {
            $wa->getRegistry()->addExtensionRegistryFile('plg_content_dc_geo');
            $wa->useScript('plg_content_dc_geo.admin');

            return $wa->getRegistry()->get('script', 'plg_content_dc_geo.admin')->getUri() !== '';
        } catch (\Throwable) {
            return false;
        }
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
