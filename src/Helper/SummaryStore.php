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
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Reads and writes the quick answer inside #__content.attribs.
 * A short lock stops two first page views from calling the API together.
 */
final class SummaryStore
{
    public const KEY = 'dc_geo_summary';

    private const LOCK = 'dc_geo_lock';

    private const FAILED = 'dc_geo_failed_at';

    public function summaryFromItem(object $item): string
    {
        $data = $this->decodeItem($item);

        if ($data === null) {
            return '';
        }

        return trim((string) ($data[self::KEY] ?? ''));
    }

    /**
     * Marks the article as in progress. Returns false when a summary, a fresh lock or a recent failure already exists.
     */
    public function claim(int $id, int $retryAfter = 3600, int $lockSeconds = 120): bool
    {
        $row = $this->load($id);

        if ($row === null || $row['data'] === null) {
            return false;
        }

        $data = $row['data'];

        if (trim((string) ($data[self::KEY] ?? '')) !== '') {
            return false;
        }

        $now  = time();
        $lock = (int) ($data[self::LOCK] ?? 0);

        if ($lock > $now - $lockSeconds) {
            return false;
        }

        $failed = (int) ($data[self::FAILED] ?? 0);

        if ($failed > $now - $retryAfter) {
            return false;
        }

        $data[self::LOCK] = $now;

        return $this->replace($id, $row['raw'], $data);
    }

    public function saveSummary(int $id, string $summary): bool
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $row = $this->load($id);

            if ($row === null || $row['data'] === null) {
                return false;
            }

            $data = $row['data'];
            $data[self::KEY] = $summary;
            unset($data[self::LOCK], $data[self::FAILED]);

            if ($this->replace($id, $row['raw'], $data)) {
                return true;
            }
        }

        return false;
    }

    public function markFailure(int $id): void
    {
        $row = $this->load($id);

        if ($row === null || $row['data'] === null) {
            return;
        }

        $data = $row['data'];
        unset($data[self::LOCK]);
        $data[self::FAILED] = time();
        $this->replace($id, $row['raw'], $data);
    }

    public function syncItem(object $item, string $summary): void
    {
        if ($item->attribs instanceof Registry) {
            $item->attribs->set(self::KEY, $summary);
            $item->attribs->remove(self::LOCK);
            $item->attribs->remove(self::FAILED);

            return;
        }

        $data = $this->decodeItem($item);

        if ($data === null) {
            return;
        }

        $data[self::KEY] = $summary;
        unset($data[self::LOCK], $data[self::FAILED]);

        if (\is_string($item->attribs ?? null) || !isset($item->attribs) || \is_array($item->attribs)) {
            $encoded = $this->encode($data);

            if ($encoded !== null) {
                $item->attribs = $encoded;
            }
        }
    }

    /**
     * @return array{raw: string, data: array<string, mixed>|null}|null
     */
    private function load(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $db = $this->db();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'attribs']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = ' . $id);

        $row = $db->setQuery($query)->loadObject();

        if ($row === null) {
            return null;
        }

        $raw = $row->attribs;

        if ($raw === null) {
            $raw = '';
        }

        $raw = (string) $raw;

        if ($raw === '') {
            return ['raw' => '', 'data' => []];
        }

        $data = $this->decode($raw);

        return ['raw' => $raw, 'data' => $data];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function replace(int $id, string $raw, array $data): bool
    {
        $encoded = $this->encode($data);

        if ($encoded === null) {
            return false;
        }

        $db = $this->db();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__content'))
            ->set($db->quoteName('attribs') . ' = ' . $db->quote($encoded))
            ->where($db->quoteName('id') . ' = ' . $id);

        if ($raw === '') {
            $query->where(
                '('
                . $db->quoteName('attribs') . ' IS NULL OR '
                . $db->quoteName('attribs') . ' = ' . $db->quote('')
                . ')'
            );
        } else {
            $query->where($db->quoteName('attribs') . ' = ' . $db->quote($raw));
        }

        $db->setQuery($query)->execute();

        return $db->getAffectedRows() === 1;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeItem(object $item): ?array
    {
        $raw = $item->attribs ?? '';

        if ($raw instanceof Registry) {
            $array = $raw->toArray();

            return \is_array($array) ? $array : [];
        }

        if (\is_array($raw)) {
            return $raw;
        }

        if (\is_object($raw)) {
            return (array) $raw;
        }

        if (!\is_string($raw) || $raw === '') {
            return [];
        }

        return $this->decode($raw);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $raw): ?array
    {
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function encode(array $data): ?string
    {
        if ($data === []) {
            return '{}';
        }

        try {
            return json_encode(
                $data,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            );
        } catch (\JsonException) {
            return null;
        }
    }

    private function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
