<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Content.dc_geo
 *
 * @author      Paweł Nosko
 * @copyright   Copyright (C) Design Cart. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Content\Dcgeo\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

/**
 * Section heading per content language. Empty values fall back to a built-in translation.
 */
final class SectionTitles
{
    /**
     * @var array<string, string>
     */
    private const DEFAULTS = [
        'pl-PL' => 'Szybka odpowiedź',
        'en-GB' => 'Quick answer',
        'en-US' => 'Quick answer',
        'de-DE' => 'Schnelle Antwort',
        'de-AT' => 'Schnelle Antwort',
        'de-CH' => 'Schnelle Antwort',
        'fr-FR' => 'Réponse rapide',
        'es-ES' => 'Respuesta rápida',
        'it-IT' => 'Risposta rapida',
        'cs-CZ' => 'Rychlá odpověď',
        'sk-SK' => 'Rýchla odpoveď',
        'uk-UA' => 'Швидка відповідь',
        'ru-RU' => 'Краткий ответ',
        'nl-NL' => 'Snel antwoord',
        'pt-PT' => 'Resposta rápida',
        'pt-BR' => 'Resposta rápida',
        'sv-SE' => 'Snabbt svar',
        'nb-NO' => 'Raskt svar',
        'da-DK' => 'Hurtigt svar',
        'fi-FI' => 'Nopea vastaus',
        'hu-HU' => 'Gyors válasz',
        'ro-RO' => 'Răspuns rapid',
        'bg-BG' => 'Бърз отговор',
        'hr-HR' => 'Brzi odgovor',
        'sl-SI' => 'Hiter odgovor',
        'lt-LT' => 'Greitas atsakymas',
        'lv-LV' => 'Ātra atbilde',
        'et-EE' => 'Kiire vastus',
        'el-GR' => 'Γρήγορη απάντηση',
        'tr-TR' => 'Hızlı cevap',
        'ar-AA' => 'إجابة سريعة',
        'zh-CN' => '快速回答',
        'ja-JP' => 'クイックアンサー',
        'ko-KR' => '빠른 답변',
    ];

    public static function fallback(string $langCode): string
    {
        $langCode = self::normaliseCode($langCode);

        if (isset(self::DEFAULTS[$langCode])) {
            return self::DEFAULTS[$langCode];
        }

        $primary = strtolower(substr($langCode, 0, 2));

        foreach (self::DEFAULTS as $code => $title) {
            if (str_starts_with(strtolower($code), $primary)) {
                return $title;
            }
        }

        return Text::_('PLG_CONTENT_DC_GEO_DEFAULT_TITLE');
    }

    public static function resolve(Registry $params, string $langCode): string
    {
        $stored   = self::stored($params);
        $langCode = self::normaliseCode($langCode);

        if (!empty($stored[$langCode])) {
            return $stored[$langCode];
        }

        $primary = strtolower(substr($langCode, 0, 2));

        foreach ($stored as $code => $title) {
            if ($title !== '' && str_starts_with(strtolower($code), $primary)) {
                return $title;
            }
        }

        return self::fallback($langCode);
    }

    /**
     * @return array<string, string> lang code => label
     */
    public static function languages(): array
    {
        $items = [];

        try {
            $content = LanguageHelper::getContentLanguages([1]);
        } catch (\Throwable) {
            $content = [];
        }

        foreach ($content as $language) {
            $code = self::normaliseCode((string) ($language->lang_code ?? ''));

            if ($code === '') {
                continue;
            }

            $native = (string) ($language->title_native ?? '');
            $label  = $native !== '' ? $native : (string) ($language->title ?? $code);
            $items[$code] = $label !== '' ? $label : $code;
        }

        if ($items === []) {
            try {
                $installed = LanguageHelper::getInstalledLanguages(0);
            } catch (\Throwable) {
                $installed = [];
            }

            foreach ($installed as $language) {
                $code = self::normaliseCode((string) ($language->element ?? ''));

                if ($code === '') {
                    continue;
                }

                $label = (string) ($language->name ?: $code);
                $items[$code] = $label !== '' ? $label : $code;
            }
        }

        if ($items === []) {
            $current = self::normaliseCode(Factory::getApplication()->getLanguage()->getTag());
            $items[$current] = $current;
        }

        asort($items, SORT_NATURAL | SORT_FLAG_CASE);

        try {
            $current = self::normaliseCode(Factory::getApplication()->getLanguage()->getTag());
        } catch (\Throwable) {
            $current = '';
        }

        if ($current !== '' && isset($items[$current])) {
            $items = [$current => $items[$current]] + $items;
        }

        return $items;
    }

    /**
     * @return array<string, string>
     */
    public static function stored(Registry $params): array
    {
        return self::normalise($params->get('section_titles'));
    }

    public static function normalise(mixed $value): array
    {
        if ($value instanceof Registry) {
            $value = $value->toArray();
        }

        if (\is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value   = \is_array($decoded) ? $decoded : [];
        }

        if (\is_object($value)) {
            $value = (array) $value;
        }

        if (!\is_array($value)) {
            return [];
        }

        $clean = [];

        foreach ($value as $code => $title) {
            $code = self::normaliseCode((string) $code);

            if ($code === '') {
                continue;
            }

            $clean[$code] = trim((string) $title);
        }

        return $clean;
    }

    public static function normaliseCode(string $code): string
    {
        $code = str_replace('_', '-', trim($code));

        if (preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/', $code) !== 1) {
            return '';
        }

        $parts = explode('-', $code, 2);
        $parts[0] = strtolower($parts[0]);

        if (isset($parts[1])) {
            $parts[1] = strtoupper($parts[1]);
        }

        return implode('-', $parts);
    }
}
