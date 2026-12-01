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

use Joomla\Registry\Registry;

/**
 * Frontend quick-answer block.
 */
final class BlockRenderer
{
    public function html(Registry $params, string $langCode, int $articleId, string $summary): string
    {
        $summary = trim($summary);

        if ($summary === '') {
            return '';
        }

        $title   = SectionTitles::resolve($params, $langCode);
        $id      = 'dc-geo-title-' . max(0, $articleId);
        $body    = $this->paragraphs($summary);
        $classes = $this->classes((string) $params->get('css_class', ''));

        if ($body === '') {
            return '';
        }

        return '<section class="' . $classes . '" data-dc-geo="quick-answer" aria-labelledby="' . $id . '">'
            . '<h2 id="' . $id . '" class="dc-geo__title">' . $this->escape($title) . '</h2>'
            . '<div class="dc-geo__body">' . $body . '</div>'
            . '</section>';
    }

    public function css(Registry $params): string
    {
        $bg     = $this->color((string) $params->get('background', '#f7f8fa'), '#f7f8fa');
        $color  = $this->color((string) $params->get('font_color', '#1c2330'), '#1c2330');
        $border = $this->color((string) $params->get('border_color', '#d5dbe3'), '#d5dbe3');
        $title  = $this->px($params->get('title_size', 22), 22, 12, 72);
        $text   = $this->px($params->get('text_size', 16), 16, 12, 32);
        $pad    = $this->px($params->get('padding', 20), 20, 0, 80);
        $top    = $this->px($params->get('margin_top', 0), 0, 0, 200);
        $bottom = $this->px($params->get('margin_bottom', 24), 24, 0, 200);
        $width  = $this->length($params->get('width', '100%'));

        return '.dc-geo{'
            . '--dc-geo-bg:' . $bg . ';'
            . '--dc-geo-color:' . $color . ';'
            . '--dc-geo-border:' . $border . ';'
            . '--dc-geo-title-size:' . $title . ';'
            . '--dc-geo-text-size:' . $text . ';'
            . '--dc-geo-padding:' . $pad . ';'
            . '--dc-geo-margin-top:' . $top . ';'
            . '--dc-geo-margin-bottom:' . $bottom . ';'
            . '--dc-geo-width:' . $width . ';'
            . '}';
    }

    private function paragraphs(string $text): string
    {
        $text  = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $parts = preg_split("/\n{2,}/", $text) ?: [];
        $html  = '';

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $html .= '<p>' . nl2br($this->escape($part), false) . '</p>';
        }

        return $html;
    }

    private function color(string $value, string $fallback): string
    {
        $value = trim($value);

        if (preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) === 1) {
            return $value;
        }

        return $fallback;
    }

    private function px(mixed $value, int $default, int $min, int $max): string
    {
        if ($value === null || $value === '') {
            $number = $default;
        } else {
            $number = (int) $value;
        }

        $number = max($min, min($max, $number));

        return $number . 'px';
    }

    private function length(mixed $value): string
    {
        $value = trim((string) $value);

        if (preg_match('/^(\d+(?:\.\d+)?)(px|%)$/i', $value, $match) !== 1) {
            return '100%';
        }

        $number = (float) $match[1];
        $unit   = strtolower($match[2]);

        if ($unit === '%') {
            $number = max(1, min(100, $number));
        } else {
            $number = max(1, min(2400, $number));
        }

        $formatted = floor($number) === $number
            ? (string) (int) $number
            : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');

        return $formatted . $unit;
    }

    private function classes(string $value): string
    {
        $tokens = preg_split('/\s+/', trim($value)) ?: [];
        $safe   = ['dc-geo' => 'dc-geo'];

        foreach ($tokens as $token) {
            if (\count($safe) >= 21) {
                break;
            }

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/', $token) !== 1) {
                continue;
            }

            $safe[$token] = $token;
        }

        return implode(' ', $safe);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
