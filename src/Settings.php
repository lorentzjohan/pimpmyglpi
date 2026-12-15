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
use JsonException;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * Global settings, stored in `glpi_configs` (context "plugin:pimpmyglpi"): what is the same for
 * everyone, whatever the entity. The login page and the other access screens are shown before
 * any entity is known, so they are configured here. Everything else is in the visual identity
 * profiles ({@see Profile}).
 *
 * The database is the source of truth. What pages need at run time is compiled into
 * small files by {@see ThemeCompiler}, so that no query is run on every request.
 */
final readonly class Settings
{
    public const CONTEXT = 'plugin:pimpmyglpi';

    public const FORCED_PALETTE        = 'forced_palette';

    public const NOTIFICATION_APP_NAME = 'notification_app_name';

    public const COLUMN_RESIZE         = 'column_resize';

    public const LOGIN_BG_COLOR        = 'login_background_color';

    public const LOGIN_BG_FIT          = 'login_background_fit';

    public const LOGIN_LOGO_WIDTH      = 'login_logo_width';

    public const LOGIN_LOGO_HEIGHT     = 'login_logo_height';

    public const LOGIN_POSITION        = 'login_position';

    public const LOGIN_BOX_WIDTH       = 'login_box_width';

    public const LOGIN_BOX_COLOR       = 'login_box_color';

    public const LOGIN_BOX_OPACITY     = 'login_box_opacity';

    public const LOGIN_BOX_BLUR        = 'login_box_blur';

    public const LOGIN_TITLE_COLOR     = 'login_title_color';

    public const LOGIN_TEXT_COLOR      = 'login_text_color';

    public const LOGIN_TITLE           = 'login_title';

    public const LOGIN_MESSAGE         = 'login_message';

    public const LOGIN_FOOTER_MODE     = 'login_footer_mode';

    public const LOGIN_FOOTER_TEXT     = 'login_footer_text';

    public const IMAGES                = 'images';

    /** @var array<string, string> */
    public const DEFAULTS = [
        self::FORCED_PALETTE        => '',
        self::NOTIFICATION_APP_NAME => '0',
        self::COLUMN_RESIZE         => '1',
        self::LOGIN_BG_COLOR        => '',
        self::LOGIN_BG_FIT          => 'cover',
        self::LOGIN_LOGO_WIDTH      => '',
        self::LOGIN_LOGO_HEIGHT     => '',
        self::LOGIN_POSITION        => 'default',
        self::LOGIN_BOX_WIDTH       => 'default',
        self::LOGIN_BOX_COLOR       => '',
        self::LOGIN_BOX_OPACITY     => '100',
        self::LOGIN_BOX_BLUR        => '0',
        self::LOGIN_TITLE_COLOR     => '',
        self::LOGIN_TEXT_COLOR      => '',
        self::LOGIN_TITLE           => '',
        self::LOGIN_MESSAGE         => '',
        self::LOGIN_FOOTER_MODE     => 'default',
        self::LOGIN_FOOTER_TEXT     => '',
        self::IMAGES                => '{}',
    ];

    /** Allowed values of the "choice" settings. */
    public const CHOICES = [
        self::LOGIN_BG_FIT      => ['cover', 'contain', 'center', 'repeat', 'stretch'],
        self::LOGIN_POSITION    => [
            'default',
            'top-left', 'top-center', 'top-right',
            'middle-left', 'center', 'middle-right',
            'bottom-left', 'bottom-center', 'bottom-right',
            'panel-left', 'panel-right',
        ],
        self::LOGIN_BOX_WIDTH   => ['default', 'small', 'medium', 'large'],
        self::LOGIN_FOOTER_MODE => ['default', 'custom'],
    ];

    /** Bounds of the numeric settings: [min, max]. An empty value means "GLPI default". */
    public const RANGES = [
        self::LOGIN_LOGO_WIDTH  => [40, 600],
        self::LOGIN_LOGO_HEIGHT => [20, 400],
        self::LOGIN_BOX_OPACITY => [0, 100],
        self::LOGIN_BOX_BLUR    => [0, 30],
    ];

    /** Colors of the global settings. */
    public const COLORS = [
        self::LOGIN_BG_COLOR,
        self::LOGIN_BOX_COLOR,
        self::LOGIN_TITLE_COLOR,
        self::LOGIN_TEXT_COLOR,
    ];

    /** Settings of version 1.1 and older, moved into the "Default" profile by the update. */
    public const LEGACY_KEYS = [
        'app_name', 'primary_color', 'menu_color', 'colors_on_dark_palettes',
        'radius', 'font', 'custom_css', 'login_card',
    ];

    public const APP_NAME_MAX_LENGTH   = 60;

    public const TEXT_MAX_LENGTH       = 255;

    public const CUSTOM_CSS_MAX_LENGTH = 65535;

    /**
     * @param array<string, string> $values
     */
    private function __construct(private array $values) {}

    public static function load(): self
    {
        $values = [];
        foreach (Config::getConfigurationValues(self::CONTEXT, array_keys(self::DEFAULTS)) as $name => $value) {
            $values[(string) $name] = Scalar::toString($value);
        }

        return self::fromArray($values);
    }

    /**
     * @param array<string, string> $values
     */
    public static function fromArray(array $values): self
    {
        return new self(array_merge(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS)));
    }

    public function get(string $name): string
    {
        return $this->values[$name] ?? self::DEFAULTS[$name] ?? '';
    }

    /**
     * Numeric setting within its bounds, or null when empty (GLPI default).
     */
    public function getInt(string $name): ?int
    {
        $value = $this->get($name);
        if ($value === '' || !isset(self::RANGES[$name])) {
            return null;
        }

        return self::clamp(Scalar::toInt($value), ...self::RANGES[$name]);
    }

    public function isEnabled(string $name): bool
    {
        return $this->get($name) === '1';
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * Stored images of the login page, by slot.
     *
     * @return array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}>
     */
    public function getImages(): array
    {
        return self::decodeImages($this->get(self::IMAGES), ImageSlots::SCOPE_GLOBAL);
    }

    /**
     * Saves the given settings (unknown keys are ignored).
     *
     * @param array<string, string> $values
     */
    public static function save(array $values): void
    {
        Config::setConfigurationValues(self::CONTEXT, array_intersect_key($values, self::DEFAULTS));
    }

    /**
     * Adds the missing settings. The legacy settings are left for {@see Install}, which moves
     * them into the "Default" profile.
     */
    public static function install(): void
    {
        $stored  = Config::getConfigurationValues(self::CONTEXT, array_keys(self::DEFAULTS));
        $missing = array_diff_key(self::DEFAULTS, $stored);
        if ($missing !== []) {
            Config::setConfigurationValues(self::CONTEXT, $missing);
        }
    }

    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, array_merge(array_keys(self::DEFAULTS), self::LEGACY_KEYS));
    }

    /**
     * Image information stored as JSON, keeping only valid entries for the given scope.
     *
     * @return array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}>
     */
    public static function decodeImages(string $json, string $scope): array
    {
        try {
            $images = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        if (!is_array($images)) {
            return [];
        }

        $valid = [];
        foreach ($images as $slot => $image) {
            if (
                is_string($slot) && ImageSlots::isValidSlot($slot, $scope)
                && is_array($image)
                && is_string($image['ext'] ?? null) && isset(ImageStore::MIME_TYPES[$image['ext']])
                && is_string($image['hash'] ?? null) && preg_match('/^[a-f0-9]{12,64}$/', $image['hash']) === 1
            ) {
                $valid[$slot] = [
                    'ext'    => $image['ext'],
                    'mime'   => ImageStore::MIME_TYPES[$image['ext']],
                    'hash'   => $image['hash'],
                    'width'  => Scalar::toInt($image['width'] ?? 0),
                    'height' => Scalar::toInt($image['height'] ?? 0),
                    'tone'   => in_array($image['tone'] ?? '', ['light', 'dark'], true) ? Scalar::toString($image['tone']) : '',
                ];
            }
        }

        ksort($valid);

        return $valid;
    }

    /**
     * "#RRGGBB" in lowercase, or null when the value is not a 6-digit hexadecimal color.
     * An empty value means "not set" and is returned as an empty string.
     */
    public static function normalizeColor(string $value): ?string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return '';
        }

        return preg_match('/^#[0-9a-f]{6}$/', $value) === 1 ? $value : null;
    }

    /**
     * Application name: single line, no control characters, bounded length.
     */
    public static function normalizeAppName(string $value): string
    {
        return self::normalizeText($value, self::APP_NAME_MAX_LENGTH);
    }

    /**
     * Short text shown on a page (title, message, footer): single line, no control characters,
     * bounded length. It is always escaped when displayed.
     */
    public static function normalizeText(string $value, int $max_length = self::TEXT_MAX_LENGTH): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

        return trim(mb_substr(trim($value), 0, $max_length));
    }

    /**
     * A numeric setting: "" (GLPI default) or an integer within the bounds, null when invalid.
     */
    public static function normalizeInt(string $setting, string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{1,6}$/', $value) !== 1 || !isset(self::RANGES[$setting])) {
            return null;
        }

        [$min, $max] = self::RANGES[$setting];
        $number      = (int) $value;

        return $number >= $min && $number <= $max ? (string) $number : null;
    }

    public static function isValidChoice(string $setting, string $value): bool
    {
        return in_array($value, self::CHOICES[$setting] ?? [], true);
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
