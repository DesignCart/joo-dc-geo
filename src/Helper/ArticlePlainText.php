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

/**
 * Turns article HTML into a bounded plain-text excerpt for the model.
 */
final class ArticlePlainText
{
    public const MAX_CHARS = 20000;

    public static function fromArticle(object $article): string
    {
        $intro = (string) ($article->introtext ?? '');
        $full  = (string) ($article->fulltext ?? '');
        $html  = trim($intro . "\n" . $full);

        if ($html === '') {
            $html = (string) ($article->text ?? '');
        }

        return self::plain($html);
    }

    public static function plain(string $html): string
    {
        if (strlen($html) > 500000) {
            $html = substr($html, 0, 500000);
        }

        $html = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $html = str_ireplace(
            ['<br>', '<br/>', '<br />', '</p>', '</div>', '</h1>', '</h2>', '</h3>', '</h4>', '</li>', '</tr>', '</blockquote>'],
            "\n",
            $html
        );

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\{[a-z][a-z0-9_:-]*(?:\s[^}]*)?\}/iu', ' ', $text) ?? $text;
        $text = str_replace("\0", '', $text);
        $text = preg_replace("/[ \t]+\n/u", "\n", $text) ?? $text;
        $text = preg_replace("/[ \t]{2,}/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        $text = trim($text);

        if (mb_strlen($text) > self::MAX_CHARS) {
            $text = rtrim(mb_substr($text, 0, self::MAX_CHARS));
        }

        return $text;
    }

    public static function limitWords(string $text, int $max): string
    {
        $text = trim($text);

        if ($text === '' || $max < 1) {
            return $text;
        }

        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || \count($words) <= $max) {
            return $text;
        }

        $slice = implode(' ', \array_slice($words, 0, $max));

        if (preg_match('/^(.+[.!?])(?:\s.*)?$/us', $slice, $matches) === 1) {
            return trim($matches[1]);
        }

        return $slice;
    }
}
