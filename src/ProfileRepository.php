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

use DBmysql;
use RuntimeException;

use function Safe\json_encode;

/**
 * Storage of the visual identity profiles and of the profile chosen by each entity.
 *
 *  - `glpi_plugin_pimpmyglpi_profiles`: one row per profile, its settings as JSON;
 *  - `glpi_plugin_pimpmyglpi_entities`: the profile explicitly chosen by an entity. An entity
 *    without a row inherits the profile of its parent entity.
 *
 * Only used when saving or compiling: pages never query these tables.
 */
final class ProfileRepository
{
    public const PROFILES_TABLE = 'glpi_plugin_pimpmyglpi_profiles';

    public const ENTITIES_TABLE = 'glpi_plugin_pimpmyglpi_entities';

    public const PROFILE_FK     = 'plugin_pimpmyglpi_profiles_id';

    /**
     * Every profile, the "Default" profile first.
     *
     * @return array<int, Profile>
     */
    public static function all(): array
    {
        $profiles = [];
        foreach (self::rows([
            'FROM'  => self::PROFILES_TABLE,
            'ORDER' => ['is_default DESC', 'name ASC', 'id ASC'],
        ]) as $row) {
            $profile                = self::fromRow($row);
            $profiles[$profile->id] = $profile;
        }

        return $profiles;
    }

    public static function find(int $id): ?Profile
    {
        foreach (self::rows(['FROM' => self::PROFILES_TABLE, 'WHERE' => ['id' => $id], 'LIMIT' => 1]) as $row) {
            return self::fromRow($row);
        }

        return null;
    }

    /**
     * The "Default" profile, used by the root entity unless it chooses another one.
     * It always exists after the install; it is created again if it was removed by hand.
     */
    public static function getDefault(): Profile
    {
        foreach (self::rows([
            'FROM'  => self::PROFILES_TABLE,
            'WHERE' => ['is_default' => 1],
            'ORDER' => 'id ASC',
            'LIMIT' => 1,
        ]) as $row) {
            return self::fromRow($row);
        }

        $id      = self::create(__('Default', 'pimpmyglpi'), [], true);
        $profile = self::find($id);
        if (!$profile instanceof Profile) {
            throw new RuntimeException('Unable to create the default profile.');
        }

        return $profile;
    }

    /**
     * @param array<string, string> $values
     */
    public static function create(string $name, array $values, bool $is_default = false): int
    {
        $now = date('Y-m-d H:i:s');
        $db  = self::db();
        $db->insert(self::PROFILES_TABLE, [
            'name'          => Profile::normalizeName($name),
            'is_default'    => $is_default ? 1 : 0,
            'settings'      => self::encode($values),
            'date_creation' => $now,
            'date_mod'      => $now,
        ]);

        return Scalar::toInt($db->insertId());
    }

    public static function save(Profile $profile): void
    {
        self::db()->update(
            self::PROFILES_TABLE,
            [
                'name'     => Profile::normalizeName($profile->name),
                'settings' => self::encode($profile->toArray()),
                'date_mod' => date('Y-m-d H:i:s'),
            ],
            ['id' => $profile->id],
        );
    }

    public static function rename(int $id, string $name): void
    {
        self::db()->update(self::PROFILES_TABLE, ['name' => Profile::normalizeName($name), 'date_mod' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    /**
     * Deletes a profile (never the "Default" one): the entities that chose it inherit again.
     */
    public static function delete(int $id): void
    {
        $db = self::db();
        $db->delete(self::ENTITIES_TABLE, [self::PROFILE_FK => $id]);
        $db->delete(self::PROFILES_TABLE, ['id' => $id, 'is_default' => 0]);
    }

    /**
     * Profiles explicitly chosen by the entities.
     *
     * @return array<int, int> Entity ID => profile ID
     */
    public static function getAssignments(): array
    {
        $assignments = [];
        foreach (self::rows(['FROM' => self::ENTITIES_TABLE]) as $row) {
            $assignments[Scalar::toInt($row['entities_id'] ?? 0)] = Scalar::toInt($row[self::PROFILE_FK] ?? 0);
        }

        return $assignments;
    }

    public static function getAssignment(int $entities_id): ?int
    {
        return self::getAssignments()[$entities_id] ?? null;
    }

    /**
     * Chooses the profile of an entity; null: inherits the profile of its parent entity.
     */
    public static function assign(int $entities_id, ?int $profile_id): void
    {
        $db = self::db();
        if ($profile_id === null) {
            $db->delete(self::ENTITIES_TABLE, ['entities_id' => $entities_id]);
            return;
        }

        $db->updateOrInsert(
            self::ENTITIES_TABLE,
            ['entities_id' => $entities_id, self::PROFILE_FK => $profile_id],
            ['entities_id' => $entities_id],
        );
    }

    /**
     * Profile used by every entity, inheritance resolved.
     *
     * @param array<int, Profile> $profiles
     *
     * @return array<int, int> Entity ID => profile ID
     */
    public static function resolveEntities(array $profiles, int $default_id): array
    {
        $parents = [];
        foreach (self::rows(['SELECT' => ['id', 'entities_id'], 'FROM' => 'glpi_entities']) as $row) {
            $id           = Scalar::toInt($row['id'] ?? 0);
            $parents[$id] = $id === 0 ? null : Scalar::toInt($row['entities_id'] ?? 0);
        }

        $assignments = array_filter(
            self::getAssignments(),
            static fn(int $profile_id): bool => isset($profiles[$profile_id]),
        );

        return self::resolve($parents, $assignments, $default_id);
    }

    /**
     * Inheritance of the profiles along the entity tree.
     *
     * @param array<int, int|null> $parents     Entity ID => parent entity ID (null for the root)
     * @param array<int, int>      $assignments Entity ID => chosen profile ID
     *
     * @return array<int, int> Entity ID => profile ID
     */
    public static function resolve(array $parents, array $assignments, int $default_id): array
    {
        $resolved = [];
        foreach (array_keys($parents) as $entity) {
            $path    = [];
            $current = $entity;
            $profile = $default_id;
            // The depth is bounded by the number of entities: protects against a broken tree.
            for ($depth = 0; $current !== null && $depth <= count($parents); $depth++) {
                if (isset($resolved[$current])) {
                    $profile = $resolved[$current];
                    break;
                }

                if (isset($assignments[$current])) {
                    $profile = $assignments[$current];
                    break;
                }

                $path[]  = $current;
                $current = $parents[$current] ?? null;
            }

            foreach ($path as $entity_on_path) {
                $resolved[$entity_on_path] = $profile;
            }

            $resolved[$entity] ??= $profile;
        }

        ksort($resolved);

        return $resolved;
    }

    /**
     * Names of the entities that explicitly chose each profile.
     *
     * @return array<int, list<string>> Profile ID => entity names
     */
    public static function getEntityNames(): array
    {
        $names    = [];
        $rows = self::rows([
            'SELECT'    => [self::ENTITIES_TABLE . '.' . self::PROFILE_FK, 'glpi_entities.completename', 'glpi_entities.name'],
            'FROM'      => self::ENTITIES_TABLE,
            'INNER JOIN' => [
                'glpi_entities' => [
                    'ON' => [self::ENTITIES_TABLE => 'entities_id', 'glpi_entities' => 'id'],
                ],
            ],
            'ORDER'     => 'glpi_entities.completename',
        ]);
        foreach ($rows as $row) {
            $name = Scalar::toString($row['completename'] ?? '');
            $names[Scalar::toInt($row[self::PROFILE_FK] ?? 0)][] = $name !== '' ? $name : Scalar::toString($row['name'] ?? '');
        }

        return $names;
    }

    /**
     * Removes the choice of a deleted entity.
     */
    public static function forgetEntity(int $entities_id): void
    {
        self::db()->delete(self::ENTITIES_TABLE, ['entities_id' => $entities_id]);
    }

    /**
     * @param array<string, string> $values
     */
    private static function encode(array $values): string
    {
        return json_encode(array_intersect_key($values, Profile::DEFAULTS), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fromRow(array $row): Profile
    {
        return Profile::fromArray(
            Scalar::toInt($row['id'] ?? 0),
            Scalar::toString($row['name'] ?? ''),
            Scalar::toInt($row['is_default'] ?? 0) === 1,
            Profile::decodeValues(Scalar::toString($row['settings'] ?? '')),
        );
    }

    /**
     * Rows of a query, typed for the static analysis.
     *
     * @param array<string, mixed> $criteria
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $criteria): array
    {
        $rows = [];
        foreach (self::db()->request($criteria) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $typed = [];
            foreach ($row as $key => $value) {
                $typed[(string) $key] = $value;
            }

            $rows[] = $typed;
        }

        return $rows;
    }

    private static function db(): DBmysql
    {
        /** @var DBmysql $DB */
        global $DB;

        return $DB;
    }
}
