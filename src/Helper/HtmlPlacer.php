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
 * Inserts a fragment around the first element matched by a simple CSS selector.
 * Supported form: tag, #id, .class, tag#id, tag.class, and several classes. No combinators.
 */
final class HtmlPlacer
{
    private const VOID = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    public function place(string $html, string $fragment, string $selector, string $position): ?string
    {
        $parsed = $this->parseSelector($selector);

        if ($parsed === null || $fragment === '') {
            return null;
        }

        $open = $this->findOpenTag($html, $parsed);

        if ($open === null) {
            return null;
        }

        [$start, $end, $name, $selfClosing] = $open;

        if ($position === 'before') {
            return $this->splice($html, $start, $fragment);
        }

        if ($selfClosing || \in_array($name, self::VOID, true)) {
            return $this->splice($html, $end, $fragment);
        }

        if ($position === 'prepend') {
            return $this->splice($html, $end, $fragment);
        }

        $close = $this->findClose($html, $name, $end);

        if ($close === null) {
            return $this->splice($html, $end, $fragment);
        }

        if ($position === 'append') {
            return $this->splice($html, $close[0], $fragment);
        }

        return $this->splice($html, $close[1], $fragment);
    }

    /**
     * @return array{tag: string, id: string, classes: list<string>}|null
     */
    public function parseSelector(string $selector): ?array
    {
        $selector = trim($selector);

        if ($selector === '' || strlen($selector) > 200) {
            return null;
        }

        if (preg_match('/^(?:([A-Za-z][\w:-]*))?(?:#([A-Za-z_][\w:-]*))?((?:\.[A-Za-z_][\w:-]*)*)$/', $selector, $match) !== 1) {
            return null;
        }

        $classes = [];

        if (($match[3] ?? '') !== '') {
            $classes = array_values(array_filter(explode('.', $match[3]), static fn (string $class): bool => $class !== ''));
        }

        $tag = strtolower($match[1] ?? '');
        $id  = $match[2] ?? '';

        if ($tag === '' && $id === '' && $classes === []) {
            return null;
        }

        return [
            'tag'     => $tag,
            'id'      => $id,
            'classes' => $classes,
        ];
    }

    /**
     * @param  array{tag: string, id: string, classes: list<string>}  $selector
     * @return array{0: int, 1: int, 2: string, 3: bool}|null
     */
    private function findOpenTag(string $html, array $selector): ?array
    {
        $length = \strlen($html);
        $offset = 0;

        while ($offset < $length) {
            $start = strpos($html, '<', $offset);

            if ($start === false) {
                return null;
            }

            if (substr($html, $start, 4) === '<!--') {
                $end    = strpos($html, '-->', $start + 4);
                $offset = $end === false ? $length : $end + 3;
                continue;
            }

            $next = $html[$start + 1] ?? '';

            if ($next === '/' || $next === '!' || $next === '?') {
                $offset = $start + 1;
                continue;
            }

            $tag = $this->readTag($html, $start);

            if ($tag === null) {
                $offset = $start + 1;
                continue;
            }

            [$name, $attributes, $end, $selfClosing] = $tag;

            if ($name === 'script' || $name === 'style') {
                $close  = stripos($html, '</' . $name, $end);
                $offset = $close === false ? $length : strpos($html, '>', $close) + 1;
                continue;
            }

            if ($this->matches($name, $attributes, $selector)) {
                return [$start, $end, $name, $selfClosing || \in_array($name, self::VOID, true)];
            }

            $offset = $end;
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: bool}|null
     */
    private function readTag(string $html, int $start): ?array
    {
        $length = \strlen($html);
        $quote  = '';

        for ($index = $start + 1; $index < $length; $index++) {
            $character = $html[$index];

            if ($quote !== '') {
                if ($character === $quote && ($html[$index - 1] ?? '') !== '\\') {
                    $quote = '';
                }

                continue;
            }

            if ($character === '"' || $character === "'") {
                $quote = $character;
                continue;
            }

            if ($character !== '>') {
                continue;
            }

            $raw = substr($html, $start, $index - $start + 1);

            if (preg_match('/^<([A-Za-z][\w:-]*)\b(.*)$/s', $raw, $match) !== 1) {
                return null;
            }

            $attributes  = substr($match[2], 0, -1);
            $selfClosing = str_ends_with(rtrim($attributes), '/');

            return [strtolower($match[1]), $attributes, $index + 1, $selfClosing];
        }

        return null;
    }

    /**
     * @param  array{tag: string, id: string, classes: list<string>}  $selector
     */
    private function matches(string $name, string $attributes, array $selector): bool
    {
        if ($selector['tag'] !== '' && $selector['tag'] !== $name) {
            return false;
        }

        if ($selector['id'] !== '') {
            if (preg_match('/\bid\s*=\s*(["\'])(.*?)\1/i', $attributes, $match) !== 1 || $match[2] !== $selector['id']) {
                return false;
            }
        }

        if ($selector['classes'] !== []) {
            if (preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/i', $attributes, $match) !== 1) {
                return false;
            }

            $present = preg_split('/\s+/', trim($match[2])) ?: [];

            foreach ($selector['classes'] as $class) {
                if (!\in_array($class, $present, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function findClose(string $html, string $name, int $from): ?array
    {
        $offset = $from;
        $depth  = 1;
        $length = \strlen($html);

        while ($offset < $length && $depth > 0) {
            $start = strpos($html, '<', $offset);

            if ($start === false) {
                return null;
            }

            if (substr($html, $start, 4) === '<!--') {
                $end    = strpos($html, '-->', $start + 4);
                $offset = $end === false ? $length : $end + 3;
                continue;
            }

            if (preg_match('/\G<\/([A-Za-z][\w:-]*)\s*>/A', $html, $match, 0, $start) === 1) {
                if (strtolower($match[1]) === $name) {
                    $depth--;

                    if ($depth === 0) {
                        return [$start, $start + \strlen($match[0])];
                    }
                }

                $offset = $start + \strlen($match[0]);
                continue;
            }

            $tag = $this->readTag($html, $start);

            if ($tag === null) {
                $offset = $start + 1;
                continue;
            }

            [$tagName, , $tagEnd, $selfClosing] = $tag;

            if ($tagName === $name && !$selfClosing && !\in_array($tagName, self::VOID, true)) {
                $depth++;
            }

            if ($tagName === 'script' || $tagName === 'style') {
                $close  = stripos($html, '</' . $tagName, $tagEnd);
                $offset = $close === false ? $length : strpos($html, '>', $close) + 1;
                continue;
            }

            $offset = $tagEnd;
        }

        return null;
    }

    private function splice(string $html, int $offset, string $fragment): string
    {
        return substr($html, 0, $offset) . $fragment . substr($html, $offset);
    }
}
