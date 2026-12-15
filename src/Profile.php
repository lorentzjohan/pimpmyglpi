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

use JsonException;

/**
 * A visual identity profile: what users see once logged in (tab title, favicon, logos,
 * colors, font, footer, helpdesk home page, custom CSS).
 *
 * Every entity uses a profile, chosen in its "UI customization" tab; an entity without a
 * choice uses the profile of its parent entity, and the root entity the "Default" profile.
 * Profiles are stored in `glpi_plugin_pimpmyglpi_profiles` ({@see ProfileRepository}).
 */
final readonly class Profile
{
    public const APP_NAME          = 'app_name';

    public const PRIMARY_COLOR     = 'primary_color';

    public const SECONDARY_COLOR   = 'secondary_color';

    public const LINK_COLOR        = 'link_color';

    public const MENU_COLOR        = 'menu_color';

    public const MENU_TEXT_COLOR   = 'menu_text_color';

    public const HEADER_COLOR      = 'header_color';

    public const COLORS_ON_DARK    = 'colors_on_dark_palettes';

    public const RADIUS            = 'radius';

    public const FONT              = 'font';

    public const FOOTER_MODE       = 'footer_mode';

    public const FOOTER_TEXT       = 'footer_text';

    public const HELPDESK_HIDE_ILLUSTRATIONS = 'helpdesk_hide_illustrations';

    public const HELPDESK_BG_COLOR           = 'helpdesk_background_color';

    public const HELPDESK_TITLE_COLOR        = 'helpdesk_title_color';

    public const HELPDESK_SEARCH_PLACEHOLDER = 'helpdesk_search_placeholder';

    public const HELPDESK_SEARCH_BG          = 'helpdesk_search_background';

    public const HELPDESK_SEARCH_COLOR       = 'helpdesk_search_text_color';

    public const CUSTOM_CSS        = 'custom_css';

    public const IMAGES            = 'images';

    public const NAME_MAX_LENGTH   = 100;

    /** Name of the "Default" profile as stored: shown in the language of the user. */
    public const DEFAULT_NAME      = 'Default';

    /** @var array<string, string> */
    public const DEFAULTS = [
        self::APP_NAME                    => '',
        self::PRIMARY_COLOR               => '',
        self::SECONDARY_COLOR             => '',
        self::LINK_COLOR                  => '',
        self::MENU_COLOR                  => '',
        self::MENU_TEXT_COLOR             => '',
        self::HEADER_COLOR                => '',
        self::COLORS_ON_DARK              => '0',
        self::RADIUS                      => 'default',
        self::FONT                        => 'default',
        self::FOOTER_MODE                 => 'none',
        self::FOOTER_TEXT                 => '',
        self::HELPDESK_HIDE_ILLUSTRATIONS => '0',
        self::HELPDESK_BG_COLOR           => '',
        self::HELPDESK_TITLE_COLOR        => '',
        self::HELPDESK_SEARCH_PLACEHOLDER => '',
        self::HELPDESK_SEARCH_BG          => '',
        self::HELPDESK_SEARCH_COLOR       => '',
        self::CUSTOM_CSS                  => '',
        self::IMAGES                      => '{}',
    ];

    /** Allowed values of the "choice" settings. */
    public const CHOICES = [
        self::RADIUS      => ['default', 'square', 'rounded'],
        self::FONT        => ['default', 'system', 'sans', 'serif', 'custom'],
        self::FOOTER_MODE => ['none', 'custom'],
    ];

    /** Colors of a profile. */
    public const COLORS = [
        self::PRIMARY_COLOR,
        self::SECONDARY_COLOR,
        self::LINK_COLOR,
        self::MENU_COLOR,
        self::MENU_TEXT_COLOR,
        self::HEADER_COLOR,
        self::HELPDESK_BG_COLOR,
        self::HELPDESK_TITLE_COLOR,
        self::HELPDESK_SEARCH_BG,
        self::HELPDESK_SEARCH_COLOR,
    ];

    /** Switches ("0" / "1") of a profile. */
    public const SWITCHES = [self::COLORS_ON_DARK, self::HELPDESK_HIDE_ILLUSTRATIONS];

    /**
     * @param array<string, string> $values
     */
    private function __construct(
        public int $id,
        public string $name,
        public bool $is_default,
        private array $values,
    ) {}

    /**
     * @param array<string, string> $values
     */
    public static function fromArray(int $id, string $name, bool $is_default, array $values): self
    {
        return new self($id, $name, $is_default, array_merge(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS)));
    }

    /**
     * @return array<string, string>
     */
    public static function decodeValues(string $json): array
    {
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        $values = [];
        foreach (is_array($data) ? $data : [] as $key => $value) {
            if (is_string($key) && isset(self::DEFAULTS[$key])) {
                $values[$key] = Scalar::toString($value);
            }
        }

        return $values;
    }

    /**
     * Name shown on the pages: the stored name, except the untouched name of the "Default"
     * profile, which is translated.
     */
    public function getDisplayName(): string
    {
        return $this->is_default && $this->name === self::DEFAULT_NAME
            ? __('Default', 'pimpmyglpi')
            : $this->name;
    }

    public function get(string $name): string
    {
        return $this->values[$name] ?? self::DEFAULTS[$name] ?? '';
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * @param array<string, string> $values
     */
    public function with(array $values): self
    {
        return self::fromArray($this->id, $this->name, $this->is_default, array_merge($this->values, $values));
    }

    public function getScope(): string
    {
        return ImageSlots::profileScope($this->id);
    }

    /**
     * Stored images (and font) of the profile, by slot.
     *
     * @return array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}>
     */
    public function getImages(): array
    {
        return Settings::decodeImages($this->get(self::IMAGES), $this->getScope());
    }

    public static function isValidChoice(string $setting, string $value): bool
    {
        return in_array($value, self::CHOICES[$setting] ?? [], true);
    }

    public static function normalizeName(string $value): string
    {
        return Settings::normalizeText($value, self::NAME_MAX_LENGTH);
    }
}
