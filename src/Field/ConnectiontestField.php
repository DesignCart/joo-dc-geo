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
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

/**
 * Button that runs a live API call and prints the connection report.
 */
final class ConnectiontestField extends FormField
{
    protected $type = 'Connectiontest';

    protected function getInput()
    {
        $this->attachScript();

        $reportId = $this->id . '_report';

        return '<div class="dc-geo-test-wrap">'
            . '<button type="button" class="btn btn-primary dc-geo-test"'
            . ' data-provider="jform_params_provider"'
            . ' data-key="jform_params_api_key"'
            . ' data-model="jform_params_model"'
            . ' data-report="' . $this->escape($reportId) . '">'
            . $this->escape(Text::_('PLG_CONTENT_DC_GEO_TEST'))
            . '</button>'
            . '<div id="' . $this->escape($reportId) . '" class="dc-geo-test-report mt-3" role="status" aria-live="polite"></div>'
            . '</div>';
    }

    private function attachScript(): void
    {
        $document = Factory::getApplication()->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $wa = $document->getWebAssetManager();

        try {
            $wa->getRegistry()->addExtensionRegistryFile('plg_content_dc_geo');
            $wa->useScript('plg_content_dc_geo.admin');
            $attached = $wa->getRegistry()->get('script', 'plg_content_dc_geo.admin')->getUri() !== '';
        } catch (\Throwable) {
            $attached = false;
        }

        if (!$attached) {
            $document->addScript(
                Uri::root(true) . '/media/plg_content_dc_geo/js/admin.js?v=1.1.1',
                [],
                ['defer' => true]
            );
        }

        $document->addScriptOptions('plg_content_dc_geo', [
            'url'   => Route::_('index.php?option=com_ajax&plugin=dc_geo&group=content&format=json', false),
            'token' => Session::getFormToken(),
            'text'  => [
                'testing'    => Text::_('PLG_CONTENT_DC_GEO_TEST_WORKING'),
                'testFailed' => Text::_('PLG_CONTENT_DC_GEO_TEST_FAILED'),
                'test'       => Text::_('PLG_CONTENT_DC_GEO_TEST'),
            ],
        ]);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
