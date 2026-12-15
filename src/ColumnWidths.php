<?php

/**
 * -------------------------------------------------------------------------
 * PimpMyGLPI plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * This file is part of PimpMyGLPI.
 *
 * PimpMyGLPI is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PimpMyGLPI is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with PimpMyGLPI. If not, see <https://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 LORENTZ Johan
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/lorentzjohan
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Pimpmyglpi;

use CommonDBTM;
use DBmysql;
use JsonException;
use User;

use function Safe\json_encode;
use function Safe\preg_match;

/**
 * Column widths of the GLPI lists, saved for each user and each list (itemtype), in
 * `glpi_plugin_pimpmyglpi_columns`. Read only by the list pages, once per list, never on
 * the other pages.
 *
 * The row with an empty itemtype holds the user's preferences of the feature itself
 * (whether the resize mode is on).
 */
final class ColumnWidths
{
    public const TABLE = 'glpi_plugin_pimpmyglpi_columns';

    public const MIN_WIDTH = 40;

    public const MAX_WIDTH = 2000;

    /** Columns kept for one list: far more than GLPI can display. */
    public const MAX_COLUMNS = 200;

    private const PREFERENCES = '';

    public static function isValidItemtype(string $itemtype): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]{0,254}$/', $itemtype) === 1;
    }

    /**
     * @return array<string, int> Search option ID => width in pixels
     */
    public static function get(int $users_id, string $itemtype): array
    {
        if (!self::isValidItemtype($itemtype)) {
            return [];
        }

        return self::normalize(self::decode(self::read($users_id, $itemtype)));
    }

    /**
     * @param array<mixed> $widths Search option ID => width in pixels; invalid entries are dropped
     */
    public static function set(int $users_id, string $itemtype, array $widths): void
    {
        if (!self::isValidItemtype($itemtype)) {
            return;
        }

        $widths = self::normalize($widths);
        if ($widths === []) {
            self::db()->delete(self::TABLE, ['users_id' => $users_id, 'itemtype' => $itemtype]);
            return;
        }

        self::write($users_id, $itemtype, json_encode($widths));
    }

    public static function isResizeModeOn(int $users_id): bool
    {
        $preferences = self::decode(self::read($users_id, self::PREFERENCES));

        return ($preferences['mode'] ?? null) === 1;
    }

    public static function setResizeMode(int $users_id, bool $on): void
    {
        self::write($users_id, self::PREFERENCES, json_encode(['mode' => $on ? 1 : 0]));
    }

    /**
     * User deleted: its column widths go with it.
     */
    public static function onUserPurge(CommonDBTM $item): void
    {
        if ($item instanceof User) {
            self::db()->delete(self::TABLE, ['users_id' => $item->getID()]);
        }
    }

    /**
     * Keeps valid column keys (search option IDs, digits) and widths within the bounds.
     *
     * @param array<mixed> $widths
     *
     * @return array<string, int>
     */
    public static function normalize(array $widths): array
    {
        $valid = [];
        foreach ($widths as $column => $width) {
            $column = (string) $column;
            if (preg_match('/^\d{1,10}$/', $column) !== 1 || !is_numeric($width)) {
                continue;
            }

            $valid[$column] = max(self::MIN_WIDTH, min(self::MAX_WIDTH, (int) round((float) $width)));
            if (count($valid) >= self::MAX_COLUMNS) {
                break;
            }
        }

        return $valid;
    }

    private static function read(int $users_id, string $itemtype): string
    {
        $iterator = self::db()->request([
            'SELECT' => ['widths'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['users_id' => $users_id, 'itemtype' => $itemtype],
            'LIMIT'  => 1,
        ]);
        foreach ($iterator as $row) {
            return Scalar::toString($row['widths'] ?? '');
        }

        return '';
    }

    private static function write(int $users_id, string $itemtype, string $json): void
    {
        self::db()->updateOrInsert(
            self::TABLE,
            ['users_id' => $users_id, 'itemtype' => $itemtype, 'widths' => $json, 'date_mod' => date('Y-m-d H:i:s')],
            ['users_id' => $users_id, 'itemtype' => $itemtype],
        );
    }

    /**
     * @return array<mixed>
     */
    private static function decode(string $json): array
    {
        if ($json === '') {
            return [];
        }

        try {
            $data = json_decode($json, true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    private static function db(): DBmysql
    {
        /** @var DBmysql $DB */
        global $DB;

        return $DB;
    }
}
