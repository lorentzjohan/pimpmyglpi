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

use Config;
use DBConnection;
use DBmysql;
use JsonException;

use function Safe\json_encode;

/**
 * Install, update and uninstall of the database part of the plugin.
 *
 * The update from version 1.1 and older keeps everything as it was on screen: the previous
 * settings become the "Default" profile (used by every entity), the login page settings
 * become global settings. Files are moved later, by the web server user ({@see Runtime}).
 */
final class Install
{
    public static function install(): void
    {
        self::createTables();
        Settings::install();
        self::migrateLegacySettings();
        // Creates the "Default" profile on a new install.
        ProfileRepository::getDefault();
    }

    public static function uninstall(): void
    {
        Settings::uninstall();

        $db = self::db();
        foreach ([ProfileRepository::ENTITIES_TABLE, ProfileRepository::PROFILES_TABLE, ColumnWidths::TABLE] as $table) {
            if ($db->tableExists($table)) {
                $db->doQuery('DROP TABLE ' . $db->quoteName($table));
            }
        }
    }

    private static function createTables(): void
    {
        $db        = self::db();
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $sign      = DBConnection::getDefaultPrimaryKeySignOption();
        $options   = sprintf('ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s ROW_FORMAT=DYNAMIC', $charset, $collation);

        if (!$db->tableExists(ProfileRepository::PROFILES_TABLE)) {
            $db->doQuery(sprintf(
                'CREATE TABLE `%s` (
                    `id` int %2$s NOT NULL AUTO_INCREMENT,
                    `name` varchar(255) NOT NULL DEFAULT \'\',
                    `is_default` tinyint NOT NULL DEFAULT 0,
                    `settings` longtext,
                    `date_creation` timestamp NULL DEFAULT NULL,
                    `date_mod` timestamp NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `name` (`name`),
                    KEY `is_default` (`is_default`)
                ) %3$s',
                ProfileRepository::PROFILES_TABLE,
                $sign,
                $options,
            ));
        }

        if (!$db->tableExists(ProfileRepository::ENTITIES_TABLE)) {
            $db->doQuery(sprintf(
                'CREATE TABLE `%s` (
                    `id` int %2$s NOT NULL AUTO_INCREMENT,
                    `entities_id` int %2$s NOT NULL DEFAULT 0,
                    `%4$s` int %2$s NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `entities_id` (`entities_id`),
                    KEY `%4$s` (`%4$s`)
                ) %3$s',
                ProfileRepository::ENTITIES_TABLE,
                $sign,
                $options,
                ProfileRepository::PROFILE_FK,
            ));
        }

        if (!$db->tableExists(ColumnWidths::TABLE)) {
            $db->doQuery(sprintf(
                'CREATE TABLE `%s` (
                    `id` int %2$s NOT NULL AUTO_INCREMENT,
                    `users_id` int %2$s NOT NULL DEFAULT 0,
                    `itemtype` varchar(255) NOT NULL DEFAULT \'\',
                    `widths` text,
                    `date_mod` timestamp NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `unicity` (`users_id`, `itemtype`)
                ) %3$s',
                ColumnWidths::TABLE,
                $sign,
                $options,
            ));
        }
    }

    /**
     * Version 1.1 and older: one set of settings for everyone. They become the "Default"
     * profile; the login page images stay global.
     */
    private static function migrateLegacySettings(): void
    {
        $legacy = Config::getConfigurationValues(Settings::CONTEXT, Settings::LEGACY_KEYS);
        if ($legacy === []) {
            return;
        }

        $values = [];
        foreach ($legacy as $key => $value) {
            $values[(string) $key] = Scalar::toString($value);
        }

        $profile_values = array_intersect_key($values, Profile::DEFAULTS);
        if (($profile_values[Profile::FONT] ?? '') === 'custom') {
            $profile_values[Profile::FONT] = 'default';
        }

        // Images: one JSON for everything before, split by scope now.
        $all_images    = self::decodeLegacyImages(Scalar::toString(Config::getConfigurationValues(Settings::CONTEXT, [Settings::IMAGES])[Settings::IMAGES] ?? '{}'));
        $global_images = [];
        $profile_images = [];
        foreach ($all_images as $slot => $image) {
            if (ImageSlots::isGlobalSlot($slot)) {
                $global_images[$slot] = $image;
            } elseif (ImageSlots::isValidSlot($slot)) {
                $profile_images[$slot] = $image;
            }
        }

        $profile_values[Profile::IMAGES] = json_encode($profile_images, JSON_UNESCAPED_SLASHES);

        $global = [Settings::IMAGES => json_encode($global_images, JSON_UNESCAPED_SLASHES)];
        if (($values['login_card'] ?? '') === 'glass') {
            // Same look as the former "Frosted glass" login box.
            $global[Settings::LOGIN_BOX_OPACITY] = '80';
            $global[Settings::LOGIN_BOX_BLUR]    = '14';
        }

        $default = ProfileRepository::getDefault();
        ProfileRepository::save($default->with($profile_values));
        Settings::save($global);

        Config::deleteConfigurationValues(Settings::CONTEXT, Settings::LEGACY_KEYS);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeLegacyImages(string $json): array
    {
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        $images = [];
        foreach (is_array($data) ? $data : [] as $slot => $image) {
            if (is_string($slot)) {
                $images[$slot] = $image;
            }
        }

        return $images;
    }

    private static function db(): DBmysql
    {
        /** @var DBmysql $DB */
        global $DB;

        return $DB;
    }
}
