<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Content.dc_geo
 *
 * @author      Paweł Nosko
 * @copyright   Copyright (C) Design Cart. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Content\Dcgeo\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\AfterRenderEvent;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Model\BeforeValidateDataEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\Content\Dcgeo\Helper\AiClient;
use Joomla\Plugin\Content\Dcgeo\Helper\BlockRenderer;
use Joomla\Plugin\Content\Dcgeo\Helper\HtmlPlacer;
use Joomla\Plugin\Content\Dcgeo\Helper\SummaryStore;
use Joomla\Registry\Registry;

/**
 * Design Cart Geo — quick answer above the article, written by hand or by DeepSeek / GPT.
 */
final class Dcgeo extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    private bool $assetsReady = false;

    private static bool $loggerReady = false;

    private string $placedHtml = '';

    private string $placedSelector = '';

    private string $placedPosition = '';

    /**
     * Ajax URL uses plugin=dc_geo, which Joomla turns into the event onAjaxDc_geo.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm'         => 'onContentPrepareForm',
            'onContentBeforeDisplay'       => 'onContentBeforeDisplay',
            'onContentBeforeValidateData'  => 'onContentBeforeValidateData',
            'onAfterRender'                => 'onAfterRender',
            'onAjaxDc_geo'                 => 'onAjaxDc_geo',
        ];
    }

    public function onContentPrepareForm(PrepareFormEvent $event): void
    {
        $form = $event->getForm();

        if ($form->getName() !== 'com_content.article') {
            return;
        }

        $this->loadLanguage();

        $path = JPATH_PLUGINS . '/content/dc_geo/forms/article.xml';

        if (is_file($path)) {
            $form->loadFile($path, false);
        }
    }

    public function onContentBeforeDisplay(BeforeDisplayEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site') || $event->getContext() !== 'com_content.article') {
            return;
        }

        if ($app->getInput()->getCmd('format', 'html') !== 'html') {
            return;
        }

        $item = $event->getItem();
        $auto = (int) $this->params->get('auto', 0) === 1
            && strtoupper($app->getInput()->getMethod()) === 'GET';
        $summary = $this->quickAnswer($item, $auto);

        if ($summary === '') {
            return;
        }

        $this->addFrontendAssets();

        $html = (new BlockRenderer())->html(
            $this->params,
            $app->getLanguage()->getTag(),
            (int) ($item->id ?? 0),
            $summary
        );

        if ($html === '') {
            return;
        }

        $placement = (string) $this->params->get('placement', 'hook');
        $selector  = trim((string) $this->params->get('placement_selector', ''));

        if (
            $placement !== 'hook'
            && $selector !== ''
            && $app->getInput()->getCmd('view') === 'article'
            && $this->placedHtml === ''
        ) {
            $this->placedHtml     = $html;
            $this->placedSelector = $selector;
            $this->placedPosition = $placement;

            return;
        }

        $event->addResult($html);
    }

    /**
     * Moves the block next to a selector from the finished page HTML.
     * The content event runs before the template prints elements such as .article-toc-bar.
     */
    public function onAfterRender(AfterRenderEvent $event): void
    {
        if ($this->placedHtml === '') {
            return;
        }

        $app  = $this->getApplication();
        $body = $app->getBody();

        if ($body === '') {
            return;
        }

        $placer  = new HtmlPlacer();
        $updated = $placer->place($body, $this->placedHtml, $this->placedSelector, $this->placedPosition);

        if ($updated === null) {
            $this->log('Selector not found: ' . $this->placedSelector . '. The quick answer stays above the article text.');
            $updated = $placer->place($body, $this->placedHtml, 'article.article-content', 'before')
                ?? $placer->place($body, $this->placedHtml, 'article', 'before');
        }

        if ($updated !== null) {
            $app->setBody($updated);
        }
    }

    /**
     * Keeps the saved API key when the password field is submitted empty.
     */
    public function onContentBeforeValidateData(BeforeValidateDataEvent $event): void
    {
        $form = $event->getForm();

        if ($form->getName() !== 'com_plugins.plugin') {
            return;
        }

        $data = $event->getData();

        if (!\is_array($data)) {
            return;
        }

        if (($data['folder'] ?? '') !== 'content' || ($data['element'] ?? '') !== 'dc_geo') {
            return;
        }

        $params = $data['params'] ?? [];

        if ($params instanceof Registry) {
            $params = $params->toArray();
        }

        if (!\is_array($params) || trim((string) ($params['api_key'] ?? '')) !== '') {
            return;
        }

        $previous = trim((string) $this->params->get('api_key', ''));

        if ($previous === '') {
            return;
        }

        $params['api_key'] = $previous;
        $data['params']    = $params;
        $event->updateData($data);
    }

    public function onAjaxDc_geo(AjaxEvent $event): void
    {
        $task = $this->getApplication()->getInput()->getCmd('task', 'generate');

        if ($task === 'test') {
            $event->addResult($this->testConnection());

            return;
        }

        $event->addResult([
            'summary' => $this->generateFromEditor(),
        ]);
    }

    private function quickAnswer(object $item, bool $allowAuto): string
    {
        $store    = new SummaryStore();
        $existing = $store->summaryFromItem($item);

        if ($existing !== '') {
            return $existing;
        }

        if (!$allowAuto) {
            return '';
        }

        $client = $this->client();
        $id     = (int) ($item->id ?? 0);

        if (!$client->hasKey() || $id < 1 || (int) ($item->state ?? 0) !== 1) {
            return '';
        }

        if (!$store->claim($id)) {
            return '';
        }

        try {
            if (\function_exists('set_time_limit')) {
                @set_time_limit(60);
            }

            $summary = $client->summarize(
                $this->instruction(),
                (string) ($item->title ?? ''),
                $this->articleHtml($item),
                $this->words()
            );

            if (!$store->saveSummary($id, $summary)) {
                $this->log('Unable to store the quick answer for article ' . $id . '.');
            }

            $store->syncItem($item, $summary);
            $this->clearContentCache();

            return $summary;
        } catch (\Throwable $exception) {
            $store->markFailure($id);
            $this->log('Article ' . $id . ': ' . $exception->getMessage());

            return '';
        }
    }

    private function generateFromEditor(): string
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator') && !$app->isClient('site')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->assertToken();

        if (!$this->canGenerate()) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $input = $app->getInput();
        $html  = (string) $input->get('article', '', 'raw');
        $title = trim((string) $input->get('title', '', 'string'));

        if (strlen($html) > 500000) {
            $html = substr($html, 0, 500000);
        }

        return $this->client()->summarize($this->instruction(), $title, $html, $this->words());
    }

    /**
     * @return array{ok: bool, headline: string, rows: list<array{label: string, value: string}>}
     */
    private function testConnection(): array
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->assertToken();

        if (!$this->canTestConnection()) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $input     = $app->getInput();
        $provider  = $input->getCmd('provider', 'deepseek');
        $model     = trim((string) $input->get('model', '', 'raw'));
        $model     = preg_replace('/[^A-Za-z0-9._:-]/', '', $model) ?? '';
        $postedKey = trim((string) $input->get('api_key', '', 'raw'));

        if (strlen($postedKey) > 500) {
            $postedKey = substr($postedKey, 0, 500);
        }

        $savedKey = trim((string) $this->params->get('api_key', ''));
        $key      = $postedKey !== '' ? $postedKey : $savedKey;
        $source   = $postedKey !== '' ? 'form' : ($savedKey !== '' ? 'saved' : 'missing');

        return (new AiClient($provider, $key, $model))->probe($source);
    }

    private function canTestConnection(): bool
    {
        $user = $this->getApplication()->getIdentity();

        if ($user === null || (int) $user->id === 0) {
            return false;
        }

        return $user->authorise('core.admin')
            || $user->authorise('core.manage', 'com_plugins')
            || $user->authorise('core.edit', 'com_plugins');
    }

    private function assertToken(): void
    {
        $app    = $this->getApplication();
        $token  = Session::getFormToken();
        $header = (string) $app->getInput()->server->get('HTTP_X_CSRF_TOKEN', '', 'alnum');
        $posted = (string) $app->getInput()->post->get($token, '', 'alnum');

        if (!hash_equals($token, $header) && $posted === '') {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }
    }

    private function canGenerate(): bool
    {
        $user = $this->getApplication()->getIdentity();

        if ($user === null || (int) $user->id === 0) {
            return false;
        }

        if ($user->authorise('core.admin')) {
            return true;
        }

        foreach (['core.edit', 'core.create', 'core.manage'] as $action) {
            if ($user->authorise($action, 'com_content')) {
                return true;
            }
        }

        $input = $this->getApplication()->getInput();
        $id    = $input->getInt('id');
        $catid = $input->getInt('catid');

        if ($id > 0 && $user->authorise('core.edit', 'com_content.article.' . $id)) {
            return true;
        }

        if ($catid > 0) {
            foreach (['core.edit', 'core.create'] as $action) {
                if ($user->authorise($action, 'com_content.category.' . $catid)) {
                    return true;
                }
            }
        }

        if ($id < 1) {
            return false;
        }

        $owns = $this->ownsArticle($id, (int) $user->id);

        return $owns && (
            $user->authorise('core.edit.own', 'com_content.article.' . $id)
            || $user->authorise('core.edit.own', 'com_content')
            || ($catid > 0 && $user->authorise('core.edit.own', 'com_content.category.' . $catid))
        );
    }

    private function ownsArticle(int $id, int $userId): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('created_by'))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = ' . $id);

        return (int) $db->setQuery($query)->loadResult() === $userId;
    }

    private function addFrontendAssets(): void
    {
        if ($this->assetsReady) {
            return;
        }

        $this->assetsReady = true;
        $document = $this->getApplication()->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $wa = $document->getWebAssetManager();
        $styled = false;

        try {
            $wa->getRegistry()->addExtensionRegistryFile('plg_content_dc_geo');
            $wa->useStyle('plg_content_dc_geo.site');
            $styled = $wa->getRegistry()->get('style', 'plg_content_dc_geo.site')->getUri() !== '';
        } catch (\Throwable) {
            $styled = false;
        }

        if (!$styled) {
            $document->addStyleSheet(Uri::root(true) . '/media/plg_content_dc_geo/css/dc-geo.css?v=1.1.1');
        }

        $document->addStyleDeclaration((new BlockRenderer())->css($this->params));
    }

    private function client(): AiClient
    {
        return new AiClient(
            (string) $this->params->get('provider', 'deepseek'),
            trim((string) $this->params->get('api_key', '')),
            trim((string) $this->params->get('model', ''))
        );
    }

    private function instruction(): string
    {
        $prompt = trim((string) $this->params->get('prompt', ''));

        return $prompt !== '' ? $prompt : Text::_('PLG_CONTENT_DC_GEO_PROMPT_DEFAULT');
    }

    private function words(): int
    {
        return max(20, min(500, (int) $this->params->get('summary_words', 80)));
    }

    private function articleHtml(object $article): string
    {
        $intro = (string) ($article->introtext ?? '');
        $full  = (string) ($article->fulltext ?? '');
        $html  = trim($intro . "\n" . $full);

        if ($html === '') {
            $html = (string) ($article->text ?? '');
        }

        return $html;
    }

    private function clearContentCache(): void
    {
        try {
            $factory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);

            foreach (['com_content', 'page'] as $group) {
                $factory->createCacheController('callback', ['defaultgroup' => $group])->clean();
            }
        } catch (\Throwable $exception) {
            $this->log('Cache clean failed: ' . $exception->getMessage());
        }
    }

    private function log(string $message): void
    {
        try {
            if (!self::$loggerReady) {
                Log::addLogger(
                    ['text_file' => 'plg_content_dc_geo.php'],
                    Log::WARNING,
                    ['plg_content_dc_geo']
                );
                self::$loggerReady = true;
            }

            Log::add($message, Log::WARNING, 'plg_content_dc_geo');
        } catch (\Throwable) {
            // A missing log file must not break the article page.
        }
    }
}
