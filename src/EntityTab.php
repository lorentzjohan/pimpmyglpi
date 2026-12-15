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

use CommonGLPI;
use Config;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Session;
use Throwable;

/**
 * Section added at the end of the "UI customization" tab of an entity: the visual identity
 * profile of the entity, or the one inherited from its parent entity.
 */
final class EntityTab
{
    /** Value of the "inherit" choice. */
    public const INHERIT = 'inherit';

    /** Number of the "UI customization" tab of an entity, the same in GLPI 11 and 12. */
    public const UI_CUSTOMIZATION_TAB = 7;

    /**
     * Called by the "post_show_tab" hook after every tab: only acts on the right one.
     *
     * @param array<string, mixed> $params
     */
    public static function afterTab(array $params): void
    {
        $item    = $params['item'] ?? null;
        $options = is_array($params['options'] ?? null) ? $params['options'] : [];
        if (
            !$item instanceof Entity
            || ($options['itemtype'] ?? null) !== Entity::class
            || Scalar::toInt($options['tabnum'] ?? 0) !== self::UI_CUSTOMIZATION_TAB
        ) {
            return;
        }

        try {
            self::show($item);
        } catch (Throwable $throwable) {
            global $PHPLOGGER;
            $PHPLOGGER->error(sprintf('PimpMyGLPI: %s', $throwable->getMessage()), ['exception' => $throwable]);
        }
    }

    public static function show(Entity $entity): void
    {
        $id = $entity->getID();
        if ($id < 0 || !Session::haveRight(Config::$rightname, UPDATE) || !Session::haveAccessToEntity($id)) {
            return;
        }

        $profiles = ProfileRepository::all();
        $default  = ProfileRepository::getDefault();
        $chosen   = ProfileRepository::getAssignment($id);
        $resolved = ProfileRepository::resolveEntities($profiles, $default->id);
        $parent   = $id === 0 ? null : Scalar::toInt($entity->fields['entities_id'] ?? 0);

        $inherited_id   = $parent === null ? $default->id : ($resolved[$parent] ?? $default->id);
        $inherited_name = ($profiles[$inherited_id] ?? $default)->getDisplayName();

        $options = [
            self::INHERIT => $id === 0
                ? ($default->getDisplayName() === __('Default', 'pimpmyglpi')
                    ? __('"Default" profile', 'pimpmyglpi')
                    : sprintf(__('"Default" profile (%s)', 'pimpmyglpi'), $default->getDisplayName()))
                : sprintf(__('Inherit from the parent entity (currently: %s)', 'pimpmyglpi'), $inherited_name),
        ];
        foreach ($profiles as $profile) {
            if ($id === 0 && $profile->is_default) {
                continue;
            }

            $options[(string) $profile->id] = $profile->getDisplayName();
        }

        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        $root = Scalar::toString($CFG_GLPI['root_doc'] ?? '');

        TemplateRenderer::getInstance()->display('@pimpmyglpi/entity_tab.html.twig', [
            'form_url'     => $root . '/plugins/pimpmyglpi/entity/' . $id,
            'profiles_url' => $root . '/plugins/pimpmyglpi/config/profiles',
            'options'      => $options,
            'selected'     => $chosen !== null && isset($profiles[$chosen]) ? (string) $chosen : self::INHERIT,
            'in_use'       => ($profiles[$resolved[$id] ?? $default->id] ?? $default)->getDisplayName(),
            'csrf_token'   => GlpiCompat::getCsrfToken(),
        ]);
    }

    /**
     * URL of the "UI customization" tab of an entity.
     */
    public static function getTabUrl(Entity $entity): string
    {
        return $entity->getLinkURL() . '&forcetab=' . rawurlencode(Entity::class . '$' . self::UI_CUSTOMIZATION_TAB);
    }

    /**
     * Entity created: its profile is compiled on the next page. Only the compiled data is
     * removed here, as this also runs in the console (LDAP import, rules...).
     */
    public static function onEntityAdd(CommonGLPI $item): void
    {
        if ($item instanceof Entity) {
            self::invalidate();
        }
    }

    /**
     * Entity moved to another parent: it may inherit another profile.
     */
    public static function onEntityUpdate(CommonGLPI $item): void
    {
        if ($item instanceof Entity && in_array('entities_id', $item->updates, true)) {
            self::invalidate();
        }
    }

    public static function onEntityPurge(CommonGLPI $item): void
    {
        if (!$item instanceof Entity) {
            return;
        }

        ProfileRepository::forgetEntity($item->getID());
        self::invalidate();
    }

    private static function invalidate(): void
    {
        Filesystem::remove(ThemeCompiler::getRuntimePath());
        Runtime::reset();
    }
}
