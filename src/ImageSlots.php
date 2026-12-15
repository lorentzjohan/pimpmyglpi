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

use InvalidArgumentException;

use function Safe\preg_match;

/**
 * Image "slots": every image (and the font) the plugin can replace, with its constraints.
 *
 * Slots belong to a scope: the global settings (login page, shown to everyone) or a visual
 * identity profile. Palette-specific logos use the slot name "palette.<palette key>.<logo slot>".
 */
final class ImageSlots
{
    public const SCOPE_GLOBAL = 'global';

    public const FAVICON           = 'favicon';

    /** Main menu logo for dark menus (light logo): GLPI menus are dark, this is the default one. */
    public const LOGO_MENU               = 'logo_menu';

    /** Main menu logo for light menus (dark logo): used when the main menu color is light. */
    public const LOGO_MENU_LIGHT         = 'logo_menu_light';

    public const LOGO_MENU_REDUCED       = 'logo_menu_reduced';

    public const LOGO_MENU_REDUCED_LIGHT = 'logo_menu_reduced_light';

    /** Login page logo for a light background (dark logo). */
    public const LOGO_LOGIN              = 'logo_login';

    /** Login page logo for a dark background (light logo). */
    public const LOGO_LOGIN_DARK         = 'logo_login_dark';

    public const LOGIN_BACKGROUND        = 'login_background';

    /** Background image of the search banner of the helpdesk home page. */
    public const HELPDESK_BACKGROUND     = 'helpdesk_background';

    /** Font file of a profile. */
    public const FONT                    = 'font_file';

    /** Logos that can be replaced for a single palette, by scope. */
    public const PALETTE_LOGOS = [
        self::SCOPE_GLOBAL => [self::LOGO_LOGIN],
        'profile'          => [self::LOGO_MENU, self::LOGO_MENU_REDUCED],
    ];

    /** Every logo that can be replaced for a single palette. */
    public const ALL_PALETTE_LOGOS = [self::LOGO_MENU, self::LOGO_MENU_REDUCED, self::LOGO_LOGIN];

    public const GLOBAL_SLOTS = [self::LOGO_LOGIN, self::LOGO_LOGIN_DARK, self::LOGIN_BACKGROUND];

    public const PROFILE_SLOTS = [
        self::FAVICON,
        self::LOGO_MENU, self::LOGO_MENU_LIGHT,
        self::LOGO_MENU_REDUCED, self::LOGO_MENU_REDUCED_LIGHT,
        self::HELPDESK_BACKGROUND,
        self::FONT,
    ];

    private const LOGO_DEFINITION = [
        'types'    => ['png', 'webp', 'svg', 'jpg'],
        'max_size' => 2 * 1024 * 1024,
        'max_px'   => 4096,
    ];

    private const BACKGROUND_DEFINITION = ['types' => ['jpg', 'png', 'webp'], 'max_size' => 8 * 1024 * 1024, 'max_px' => 10000];

    /** @var array<string, array{types: list<string>, max_size: int, max_px: int}> */
    private const DEFINITIONS = [
        self::FAVICON                 => ['types' => ['ico', 'png', 'svg'], 'max_size' => 512 * 1024, 'max_px' => 1024],
        self::LOGO_MENU               => self::LOGO_DEFINITION,
        self::LOGO_MENU_LIGHT         => self::LOGO_DEFINITION,
        self::LOGO_MENU_REDUCED       => self::LOGO_DEFINITION,
        self::LOGO_MENU_REDUCED_LIGHT => self::LOGO_DEFINITION,
        self::LOGO_LOGIN              => self::LOGO_DEFINITION,
        self::LOGO_LOGIN_DARK         => self::LOGO_DEFINITION,
        self::LOGIN_BACKGROUND        => self::BACKGROUND_DEFINITION,
        self::HELPDESK_BACKGROUND     => self::BACKGROUND_DEFINITION,
        self::FONT                    => ['types' => ['woff2', 'woff', 'ttf', 'otf'], 'max_size' => 2 * 1024 * 1024, 'max_px' => 0],
    ];

    public static function profileScope(int $profile_id): string
    {
        return 'profile-' . $profile_id;
    }

    public static function isValidScope(string $scope): bool
    {
        return $scope === self::SCOPE_GLOBAL || preg_match('/^profile-[1-9]\d{0,9}$/', $scope) === 1;
    }

    /**
     * Slots of a scope, without the palette logos.
     *
     * @return list<string>
     */
    public static function getScopeSlots(string $scope): array
    {
        return $scope === self::SCOPE_GLOBAL ? self::GLOBAL_SLOTS : self::PROFILE_SLOTS;
    }

    /**
     * Logos that can be replaced for a single palette in a scope.
     *
     * @return list<string>
     */
    public static function getPaletteLogos(string $scope): array
    {
        return $scope === self::SCOPE_GLOBAL ? self::PALETTE_LOGOS[self::SCOPE_GLOBAL] : self::PALETTE_LOGOS['profile'];
    }

    public static function paletteSlot(string $palette, string $logo): string
    {
        return 'palette.' . $palette . '.' . $logo;
    }

    /**
     * @return array{base: string, palette: ?string}|null
     */
    public static function parse(string $slot): ?array
    {
        if (isset(self::DEFINITIONS[$slot])) {
            return ['base' => $slot, 'palette' => null];
        }

        if (
            preg_match('/^palette\.([a-z0-9_-]{1,64})\.([a-z_]+)$/', $slot, $matches) === 1
            && isset($matches[1], $matches[2])
            && in_array($matches[2], self::ALL_PALETTE_LOGOS, true)
        ) {
            return ['base' => $matches[2], 'palette' => $matches[1]];
        }

        return null;
    }

    /**
     * Whether the slot exists, and belongs to the given scope when one is given.
     */
    public static function isValidSlot(string $slot, ?string $scope = null): bool
    {
        $parsed = self::parse($slot);
        if ($parsed === null) {
            return false;
        }

        if ($scope === null) {
            return true;
        }

        return $parsed['palette'] === null
            ? in_array($parsed['base'], self::getScopeSlots($scope), true)
            : in_array($parsed['base'], self::getPaletteLogos($scope), true);
    }

    /**
     * Scope of a slot stored by version 1.1 and older: the login page images are global,
     * the others go to the "Default" profile.
     */
    public static function isGlobalSlot(string $slot): bool
    {
        return self::isValidSlot($slot, self::SCOPE_GLOBAL);
    }

    public static function isValidPaletteKey(string $key): bool
    {
        return preg_match('/^[a-z0-9_-]{1,64}$/', $key) === 1;
    }

    public static function isFont(string $slot): bool
    {
        return $slot === self::FONT;
    }

    /**
     * @return array{types: list<string>, max_size: int, max_px: int}
     */
    public static function getDefinition(string $slot): array
    {
        $parsed = self::parse($slot);
        if ($parsed === null) {
            throw new InvalidArgumentException(sprintf('Unknown image slot "%s".', $slot));
        }

        return self::DEFINITIONS[$parsed['base']];
    }

    /**
     * Value for the `accept` attribute of the file input.
     */
    public static function getAcceptAttribute(string $slot): string
    {
        return implode(',', array_map(
            static fn(string $ext): string => '.' . $ext . ($ext === 'jpg' ? ',.jpeg' : ''),
            self::getDefinition($slot)['types'],
        ));
    }
}
