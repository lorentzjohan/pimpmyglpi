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

use function Safe\filesize;
use function Safe\glob;
use function Safe\json_encode;
use function Safe\preg_replace;
use function Safe\preg_replace_callback;

/**
 * Compiles the settings into the files read at run time:
 *  - `theme-<profile id>.css`: the stylesheet of a profile (logos, colors, font, footer,
 *    helpdesk home page, custom CSS), followed by the login page rules, which are global;
 *  - `runtime.json`: what `plugin_init` needs (profile of each entity, title, favicon, forced
 *    palette, cache keys, texts shown by the page script).
 *
 * Logos are replaced through the CSS variables GLPI already uses (`--glpi-logo`...),
 * so no GLPI file and no template is modified.
 */
final class ThemeCompiler
{
    public const RUNTIME_VERSION = 2;

    /** Replaced by the GLPI base path when the stylesheet is served. */
    public const BASE_PATH_PLACEHOLDER = '__PIMPMYGLPI_BASE_PATH__';

    public const CUSTOM_FONT_FAMILY = 'PimpMyGLPI Custom';

    private const FONTS = [
        'system' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'sans'   => 'Arial, "Helvetica Neue", Helvetica, sans-serif',
        'serif'  => 'Georgia, Cambria, "Times New Roman", serif',
    ];

    private const FONT_FORMATS = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype'];

    private const RADIUS = [
        'square'  => ['0', '0', '0', '0'],
        'rounded' => ['0.75rem', '0.5rem', '1rem', '1.25rem'],
    ];

    /** Width of the login box (or of the side panel), by size. */
    private const BOX_WIDTHS = ['small' => '24rem', 'medium' => '32rem', 'large' => '44rem'];

    private const PANEL_WIDTHS = ['default' => '28rem', 'small' => '24rem', 'medium' => '30rem', 'large' => '38rem'];

    public static function getDirectory(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/pimpmyglpi';
    }

    public static function getCssPath(int $profile_id): string
    {
        return self::getDirectory() . '/theme-' . $profile_id . '.css';
    }

    /**
     * Stylesheet of version 1.1 and older, removed by the first compilation.
     */
    public static function getLegacyCssPath(): string
    {
        return self::getDirectory() . '/theme.css';
    }

    public static function getRuntimePath(): string
    {
        return self::getDirectory() . '/runtime.json';
    }

    /**
     * Removes the compiled files: they are compiled again on the next page.
     */
    public static function clear(): void
    {
        Filesystem::remove(self::getRuntimePath());
        Filesystem::remove(self::getLegacyCssPath());
        foreach (self::getCompiledCssFiles() as $file) {
            Filesystem::remove($file);
        }
    }

    /**
     * Rebuilds every file from the database and returns the runtime data.
     *
     * @return array<string, mixed>
     */
    public static function compile(): array
    {
        $default  = ProfileRepository::getDefault();
        ImageStore::migrateLegacyFiles($default->id);

        $profiles = ProfileRepository::all();
        $entities = ProfileRepository::resolveEntities($profiles, $default->id);

        return self::compileFrom(Settings::load(), $profiles, $entities, $default->id);
    }

    /**
     * @param array<int, Profile> $profiles
     * @param array<int, int>     $entities Entity ID => profile ID
     *
     * @return array<string, mixed>
     */
    public static function compileFrom(Settings $settings, array $profiles, array $entities, int $default_id): array
    {
        $global_images = $settings->getImages();
        $login_css     = self::buildLoginCss($settings, $global_images);

        $runtime_profiles = [];
        $written          = [];
        foreach ($profiles as $profile) {
            $css  = self::buildCss($profile, $login_css, $global_images !== []);
            $path = self::getCssPath($profile->id);
            Filesystem::write($path, $css);
            $written[] = $path;

            $images = $profile->getImages();
            $runtime_profiles[(string) $profile->id] = [
                'app_name'    => $profile->get(Profile::APP_NAME),
                'css'         => $css === '' ? '' : substr(sha1($css), 0, 16),
                'theme_color' => $profile->get(Profile::PRIMARY_COLOR) ?: $profile->get(Profile::MENU_COLOR),
                'footer'      => $profile->get(Profile::FOOTER_MODE) === 'custom' ? $profile->get(Profile::FOOTER_TEXT) : '',
                'placeholder' => $profile->get(Profile::HELPDESK_SEARCH_PLACEHOLDER),
                'images'      => self::runtimeImages($images),
            ];
        }

        // Profiles deleted meanwhile, and the stylesheet of version 1.1 and older.
        foreach (self::getCompiledCssFiles() as $file) {
            if (!in_array($file, $written, true)) {
                Filesystem::remove($file);
            }
        }

        Filesystem::remove(self::getLegacyCssPath());

        $runtime = [
            'version'               => self::RUNTIME_VERSION,
            'default_profile'       => $default_id,
            'forced_palette'        => $settings->get(Settings::FORCED_PALETTE),
            'notification_app_name' => $settings->isEnabled(Settings::NOTIFICATION_APP_NAME),
            'column_resize'         => $settings->isEnabled(Settings::COLUMN_RESIZE),
            'login'                 => [
                'title'   => $settings->get(Settings::LOGIN_TITLE),
                'message' => $settings->get(Settings::LOGIN_MESSAGE),
                'footer'  => $settings->get(Settings::LOGIN_FOOTER_MODE) === 'custom' ? $settings->get(Settings::LOGIN_FOOTER_TEXT) : '',
            ],
            'images'                => self::runtimeImages($global_images),
            'profiles'              => $runtime_profiles,
            'entities'              => array_map(intval(...), $entities),
        ];

        Filesystem::write(self::getRuntimePath(), json_encode($runtime, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $runtime;
    }

    /**
     * Stylesheet of a profile: its own rules, the login page rules, then its custom CSS
     * (always last, so that it can override everything).
     */
    public static function buildCss(Profile $profile, string $login_css = '', bool $has_login_logo = false): string
    {
        $blocks = self::buildProfileBlocks($profile, $has_login_logo);
        if ($login_css !== '') {
            $blocks[] = $login_css;
        }

        $custom = self::sanitizeCustomCss($profile->get(Profile::CUSTOM_CSS));
        if ($custom !== '') {
            $blocks[] = "/* Custom CSS */\n" . $custom;
        }

        if ($blocks === []) {
            return '';
        }

        return "/* Generated by PimpMyGLPI: edit it from Setup > Plugins > PimpMyGLPI. */\n\n"
            . implode("\n\n", $blocks) . "\n";
    }

    /**
     * @return list<string>
     */
    private static function buildProfileBlocks(Profile $profile, bool $has_login_logo): array
    {
        $blocks = [];
        $images = $profile->getImages();
        $scope  = $profile->getScope();

        // ---- Logos ---------------------------------------------------------------------
        // Each logo has a variant for dark and for light backgrounds; the one that matches the
        // actual background is used. A missing variant falls back to the other one.
        $menu_dark     = self::firstUrl($scope, $images, ImageSlots::LOGO_MENU, ImageSlots::LOGO_MENU_LIGHT);
        $menu_light    = self::firstUrl($scope, $images, ImageSlots::LOGO_MENU_LIGHT, ImageSlots::LOGO_MENU);
        $reduced_dark  = self::firstUrl($scope, $images, ImageSlots::LOGO_MENU_REDUCED, ImageSlots::LOGO_MENU_REDUCED_LIGHT);
        $reduced_light = self::firstUrl($scope, $images, ImageSlots::LOGO_MENU_REDUCED_LIGHT, ImageSlots::LOGO_MENU_REDUCED);

        $root = [];
        // GLPI menus are dark in every palette.
        if ($menu_dark !== null) {
            $root['--glpi-logo'] = $menu_dark;
        }

        if ($reduced_dark !== null) {
            $root['--glpi-logo-reduced'] = $reduced_dark;
        }

        if ($root !== []) {
            $blocks[] = self::rule(':root', $root);
        }

        // Light main menu (custom color): logos for light menus, or GLPI's dark logos.
        $menu_color = $profile->get(Profile::MENU_COLOR);
        if ($menu_color !== '' && self::isLight($menu_color)) {
            $blocks[] = self::rule(self::colorScope($profile), [
                '--glpi-logo'         => $menu_light ?? 'var(--glpi-logo-dark)',
                '--glpi-logo-reduced' => $reduced_light ?? 'var(--glpi-logo-dark-reduced)',
            ]);
        }

        $palette_logos = [];
        foreach (array_keys($images) as $slot) {
            $parsed = ImageSlots::parse($slot);
            if ($parsed === null || $parsed['palette'] === null) {
                continue;
            }

            $selector = sprintf(':root[data-glpi-theme="%s"]', $parsed['palette']);
            $url      = self::url($scope, $slot, $images);
            if ($parsed['base'] === ImageSlots::LOGO_MENU) {
                $palette_logos[$selector]['--glpi-logo'] = $url;
            } elseif ($parsed['base'] === ImageSlots::LOGO_MENU_REDUCED) {
                $palette_logos[$selector]['--glpi-logo-reduced'] = $url;
            }
        }

        foreach ($palette_logos as $selector => $declarations) {
            $blocks[] = self::rule($selector, $declarations);
        }

        $has_logo = $has_login_logo;
        foreach (array_keys($images) as $slot) {
            $base = ImageSlots::parse($slot)['base'] ?? '';
            if (!in_array($base, [ImageSlots::FAVICON, ImageSlots::HELPDESK_BACKGROUND, ImageSlots::FONT], true)) {
                $has_logo = true;
                break;
            }
        }

        if ($has_logo) {
            // Custom logos rarely have GLPI's exact ratio: fit them in GLPI's boxes.
            $blocks[] = self::rule('.page .glpi-logo, .navbar-brand .glpi-logo', [
                'background-size'     => 'contain !important',
                'background-position' => 'center !important',
            ]);
            $blocks[] = self::rule('.page-anonymous .glpi-logo', ['object-fit' => 'contain']);
        }

        // ---- Colors --------------------------------------------------------------------
        $colors  = [];
        $primary = $profile->get(Profile::PRIMARY_COLOR);
        if ($primary !== '') {
            $colors['--tblr-primary-rgb'] = self::rgb($primary);
            $colors['--tblr-primary']     = $primary;
            $colors['--tblr-primary-fg']  = self::contrast($primary);
        }

        $secondary = $profile->get(Profile::SECONDARY_COLOR);
        if ($secondary !== '') {
            $colors['--tblr-secondary-rgb'] = self::rgb($secondary);
            $colors['--tblr-secondary']     = $secondary;
            $colors['--tblr-secondary-fg']  = self::contrast($secondary);
        }

        $link = $profile->get(Profile::LINK_COLOR);
        if ($link !== '') {
            $colors['--tblr-link-color-rgb']       = self::rgb($link);
            $colors['--tblr-link-color']           = $link;
            $colors['--tblr-link-hover-color-rgb'] = self::rgb($link);
            $colors['--tblr-link-hover-color']     = $link;
        }

        $menu_text = $profile->get(Profile::MENU_TEXT_COLOR);
        if ($menu_color !== '') {
            $colors['--glpi-mainmenu-bg'] = $menu_color;
        }

        if ($menu_color !== '' || $menu_text !== '') {
            $fg = $menu_text !== '' ? $menu_text : self::contrast($menu_color, '#f4f6fa');
            $colors['--glpi-mainmenu-fg']       = $fg;
            $colors['--glpi-mainmenu-fg-muted'] = sprintf('rgba(%s, 0.7)', self::rgb($fg));
        }

        if ($colors !== []) {
            $blocks[] = self::rule(self::colorScope($profile), $colors);
        }

        $header = $profile->get(Profile::HEADER_COLOR);
        if ($header !== '') {
            $fg = self::contrast($header);
            $blocks[] = self::rule(self::colorScope($profile) . ' header.navbar[data-testid="main-header"]:not(.topbar)', [
                'background-color'      => $header . ' !important',
                'color'                 => $fg,
                '--tblr-body-color'     => $fg,
                '--tblr-muted'          => sprintf('rgba(%s, 0.75)', self::rgb($fg)),
                '--tblr-secondary'      => sprintf('rgba(%s, 0.75)', self::rgb($fg)),
                '--tblr-link-color'     => $fg,
                '--tblr-link-color-rgb' => self::rgb($fg),
                '--tblr-navbar-color'   => $fg,
            ]);
        }

        // ---- Shape and font ------------------------------------------------------------
        $style  = [];
        $radius = $profile->get(Profile::RADIUS);
        if (isset(self::RADIUS[$radius])) {
            [$base, $small, $large, $xl] = self::RADIUS[$radius];
            $style['--tblr-border-radius']    = $base;
            $style['--tblr-border-radius-sm'] = $small;
            $style['--tblr-border-radius-lg'] = $large;
            $style['--tblr-border-radius-xl'] = $xl;
        }

        $font_family = self::fontFamily($profile, $images);
        if ($font_family !== null) {
            if ($profile->get(Profile::FONT) === 'custom') {
                $font = $images[ImageSlots::FONT];
                $blocks[] = self::rule('@font-face', [
                    'font-family'  => '"' . self::CUSTOM_FONT_FAMILY . '"',
                    'src'          => sprintf('%s format("%s")', self::url($scope, ImageSlots::FONT, $images), self::FONT_FORMATS[$font['ext']] ?? 'woff2'),
                    'font-display' => 'swap',
                ]);
            }

            $style['--tblr-font-sans-serif']  = $font_family;
            $style['--tblr-body-font-family'] = $font_family;
        }

        if ($style !== []) {
            $blocks[] = self::rule(':root[data-glpi-theme]', $style);
            if ($font_family !== null) {
                $blocks[] = self::rule('body', ['font-family' => $font_family]);
            }
        }

        // ---- Helpdesk home page --------------------------------------------------------
        $helpdesk = self::buildHelpdeskBlocks($profile, $images);
        array_push($blocks, ...$helpdesk);

        return array_values(array_filter($blocks, static fn(string $block): bool => $block !== ''));
    }

    /**
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     *
     * @return list<string>
     */
    private static function buildHelpdeskBlocks(Profile $profile, array $images): array
    {
        $blocks = [];
        $banner = '.helpdesk-home-container .search-banner';

        if ($profile->get(Profile::HELPDESK_HIDE_ILLUSTRATIONS) === '1') {
            $blocks[] = self::rule($banner . ' .scene', ['display' => 'none !important']);
        }

        $background = [];
        $bg_color   = $profile->get(Profile::HELPDESK_BG_COLOR);
        if ($bg_color !== '') {
            $background['--glpi-helpdesk-header'] = $bg_color;
            $background['background-color']       = $bg_color;
        }

        if (isset($images[ImageSlots::HELPDESK_BACKGROUND])) {
            $background['background-image']    = self::url($profile->getScope(), ImageSlots::HELPDESK_BACKGROUND, $images);
            $background['background-size']     = 'cover';
            $background['background-position'] = 'center';
            $background['background-repeat']   = 'no-repeat';
        }

        if ($background !== []) {
            $blocks[] = self::rule($banner, $background);
        }

        $title = $profile->get(Profile::HELPDESK_TITLE_COLOR);
        if ($title !== '') {
            $blocks[] = self::rule($banner . ' h1', ['color' => $title . ' !important']);
        }

        $search_bg    = $profile->get(Profile::HELPDESK_SEARCH_BG);
        $search_color = $profile->get(Profile::HELPDESK_SEARCH_COLOR);
        if ($search_bg !== '' || $search_color !== '') {
            $search = [];
            if ($search_bg !== '') {
                $search['background-color'] = $search_bg . ' !important';
                $search['border-color']     = $search_bg . ' !important';
            }

            if ($search_color !== '') {
                $search['color'] = $search_color . ' !important';
            }

            $blocks[] = self::rule($banner . ' .home-search', $search);
            if ($search_color !== '') {
                $blocks[] = self::rule($banner . ' .home-search::placeholder', ['color' => $search_color . ' !important', 'opacity' => '0.8']);
                $blocks[] = self::rule($banner . ' .search-bar-container .input-icon-addon', ['color' => $search_color . ' !important']);
            }
        }

        return $blocks;
    }

    /**
     * Rules of the login page and of the other access screens (password forgotten, session
     * expired, login error, maintenance): every page that uses the GLPI "anonymous" layout.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     */
    public static function buildLoginCss(Settings $settings, array $images): string
    {
        $blocks = [];
        $scope  = ImageSlots::SCOPE_GLOBAL;

        // ---- Logos ---------------------------------------------------------------------
        $login_light = self::firstUrl($scope, $images, ImageSlots::LOGO_LOGIN, ImageSlots::LOGO_LOGIN_DARK);
        $login_dark  = self::firstUrl($scope, $images, ImageSlots::LOGO_LOGIN_DARK, ImageSlots::LOGO_LOGIN);

        // GLPI shows --glpi-logo-dark-login on light palettes and --glpi-logo-light-login on
        // dark palettes. When the plugin sets the background, its tone decides instead.
        $root       = [];
        $login_tone = self::getLoginLogoTone($settings, $images);
        if ($login_tone === null) {
            if ($login_light !== null) {
                $root['--glpi-logo-dark-login'] = $login_light;
            }

            if ($login_dark !== null) {
                $root['--glpi-logo-light-login'] = $login_dark;
            }
        } else {
            $login_logo = $login_tone === 'dark' ? $login_dark : $login_light;
            if ($login_logo !== null) {
                $root['--glpi-logo-dark-login']  = $login_logo;
                $root['--glpi-logo-light-login'] = $login_logo;
            } elseif ($login_tone === 'dark') {
                // GLPI's own logos: the light one on a dark background...
                $root['--glpi-logo-dark-login'] = 'var(--glpi-logo-light-login)';
            } else {
                // ... and the dark one on a light background.
                $root['--glpi-logo-light-login'] = 'var(--glpi-logo-dark-login)';
            }
        }

        if ($root !== []) {
            $blocks[] = self::rule(':root', $root);
        }

        foreach (array_keys($images) as $slot) {
            $parsed = ImageSlots::parse($slot);
            if ($parsed !== null && $parsed['palette'] !== null && $parsed['base'] === ImageSlots::LOGO_LOGIN) {
                $url      = self::url($scope, $slot, $images);
                $blocks[] = self::rule(sprintf(':root[data-glpi-theme="%s"]', $parsed['palette']), [
                    '--glpi-logo-dark-login'  => $url,
                    '--glpi-logo-light-login' => $url,
                ]);
            }
        }

        $logo_width  = $settings->getInt(Settings::LOGIN_LOGO_WIDTH);
        $logo_height = $settings->getInt(Settings::LOGIN_LOGO_HEIGHT);
        if ($logo_width !== null || $logo_height !== null) {
            $blocks[] = self::rule('.page-anonymous .glpi-logo', [
                'width'      => ($logo_width !== null ? $logo_width . 'px' : 'auto') . ' !important',
                'height'     => ($logo_height !== null ? $logo_height . 'px' : 'auto') . ' !important',
                'max-width'  => '100%',
                'object-fit' => 'contain',
            ]);
        }

        // ---- Background ----------------------------------------------------------------
        $login_bg_color = $settings->get(Settings::LOGIN_BG_COLOR);
        $has_bg_image   = isset($images[ImageSlots::LOGIN_BACKGROUND]);
        $position       = $settings->get(Settings::LOGIN_POSITION);
        $is_panel       = str_starts_with($position, 'panel-');
        if ($has_bg_image || $login_bg_color !== '') {
            $background = [];
            if ($login_bg_color !== '') {
                $background['background-color'] = $login_bg_color . ' !important';
            }

            if ($has_bg_image) {
                $background['background-image'] = self::url($scope, ImageSlots::LOGIN_BACKGROUND, $images) . ' !important';
                $background += self::backgroundFit($settings->get(Settings::LOGIN_BG_FIT));
            }

            $blocks[] = self::rule('body.welcome-anonymous', $background);

            // Text around the login box must stay readable on the new background (in the side
            // panel, it is on the panel instead).
            if (!$is_panel) {
                $light_text = self::getLoginBackgroundTone($settings, $images) !== 'light';
                $blocks[] = self::rule(
                    '.page-anonymous .container-tight > .text-center, .page-anonymous .container-tight > .text-center a, .page-anonymous .container-tight > .text-center .text-muted',
                    $light_text
                        ? ['color' => '#f8fafc !important', 'text-shadow' => '0 1px 3px rgba(0, 0, 0, 0.55)']
                        : ['color' => '#1e293b !important'],
                );
            }
        }

        // ---- Login box -----------------------------------------------------------------
        $box_surface = self::boxSurface($settings);
        $box_target  = $is_panel ? '.page-anonymous > .flex-fill > .container-tight' : '.page-anonymous .main-content-card';
        if ($box_surface !== []) {
            $blocks[] = self::rule($box_target, $box_surface);
        }

        $blocks = array_merge($blocks, self::layoutBlocks($position, $settings->get(Settings::LOGIN_BOX_WIDTH)));

        $title_color = $settings->get(Settings::LOGIN_TITLE_COLOR);
        if ($title_color !== '') {
            $blocks[] = self::rule('.page-anonymous .main-content-card h2, .page-anonymous .main-content-card .card-title, .page-anonymous .main-content-card .empty-title, .page-anonymous .main-content-card .alert-title', [
                'color' => $title_color . ' !important',
            ]);
        }

        $text_color = $settings->get(Settings::LOGIN_TEXT_COLOR);
        if ($text_color !== '') {
            $text_selector = '.page-anonymous .main-content-card, .page-anonymous .main-content-card .form-label, .page-anonymous .main-content-card .form-check-label, .page-anonymous .main-content-card .text-muted, .page-anonymous .pimpmyglpi-login-message';
            if ($is_panel) {
                $text_selector .= ', .page-anonymous .container-tight > .text-center, .page-anonymous .container-tight > .text-center a';
            }

            $blocks[] = self::rule($text_selector, ['color' => $text_color . ' !important']);
        }

        // ---- Texts added by the page script --------------------------------------------
        if ($settings->get(Settings::LOGIN_MESSAGE) !== '') {
            $blocks[] = self::rule('.page-anonymous .pimpmyglpi-login-message', [
                'margin'     => '-0.75rem 0 1.25rem',
                'text-align' => 'center',
                'color'      => 'var(--tblr-secondary)',
            ]);
        }

        if ($settings->get(Settings::LOGIN_FOOTER_MODE) === 'custom' && $settings->get(Settings::LOGIN_FOOTER_TEXT) !== '') {
            $blocks[] = self::rule('.page-anonymous .pimpmyglpi-login-footer', ['margin-bottom' => '0.35rem', 'font-weight' => '500']);
            $blocks[] = self::rule('.page-anonymous .pimpmyglpi-login-footer ~ .copyright, .page-anonymous .pimpmyglpi-login-footer ~ a.copyright', ['font-size' => '0.7rem', 'opacity' => '0.8']);
        }

        // GLPI's login page as is: nothing to add.
        if ($blocks === [] && $settings->get(Settings::LOGIN_TITLE) === '') {
            return '';
        }

        // ---- Medium screens and phones: the login page fits without scrolling ---------
        $blocks[] = "@media (max-height: 820px), (max-width: 767.98px) {\n"
            . "    .page-anonymous > .flex-fill {\n        margin-top: 0 !important;\n        padding-top: 0.75rem !important;\n        padding-bottom: 0.75rem !important;\n    }\n"
            . "    .page-anonymous > .flex-fill > .container-tight {\n        padding-top: 0.75rem !important;\n        padding-bottom: 0.75rem !important;\n    }\n"
            . "    .page-anonymous .glpi-logo {\n        margin-bottom: 0.75rem !important;\n        max-height: 90px;\n    }\n"
            . "    .page-anonymous .main-content-card .card-body {\n        padding: 1rem 1.25rem;\n    }\n"
            . "    .page-anonymous .main-content-card .card-header.mb-4,\n    .page-anonymous .main-content-card .mb-4 {\n        margin-bottom: 0.75rem !important;\n    }\n"
            . "    .page-anonymous .main-content-card .card-header {\n        padding-top: 0;\n        padding-bottom: 0.5rem;\n    }\n"
            . "    .page-anonymous .container-tight > .mt-3 {\n        margin-top: 0.5rem !important;\n    }\n"
            . '}';

        return implode("\n\n", $blocks);
    }

    /**
     * Position and width of the login box: one of nine positions on the page, or a side
     * panel on the full height of the page.
     *
     * @return list<string>
     */
    private static function layoutBlocks(string $position, string $width): array
    {
        $blocks = [];
        // The login form and the panel that plugins (for example the alerts of the News
        // plugin) add next to it go one under the other when the box is narrow.
        $narrow = $width === 'small' || $width === 'medium' || str_starts_with($position, 'panel-');

        if (str_starts_with($position, 'panel-')) {
            $panel_width = self::PANEL_WIDTHS[$width] ?? self::PANEL_WIDTHS['default'];
            $blocks[] = self::rule('.page-anonymous', ['min-height' => '100vh']);
            $blocks[] = self::rule('.page-anonymous > .flex-fill', [
                'margin'          => '0 !important',
                'padding'         => '0 !important',
                'min-height'      => '100vh',
                'justify-content' => 'stretch !important',
                'align-items'     => ($position === 'panel-left' ? 'flex-start' : 'flex-end') . ' !important',
            ]);
            $blocks[] = self::rule('.page-anonymous > .flex-fill > .container-tight', [
                'margin'          => '0 !important',
                'width'           => '100%',
                'max-width'       => $panel_width . ' !important',
                'min-height'      => '100vh',
                'display'         => 'flex',
                'flex-direction'  => 'column',
                'justify-content' => 'center',
                'padding'         => '1.5rem 2rem !important',
                'box-shadow'      => '0 0 40px rgba(0, 0, 0, 0.25)',
            ]);
            $blocks[] = self::rule('.page-anonymous > .flex-fill > .container-tight > main > .main-content-card, .page-anonymous > .flex-fill > .container-tight > .main-content-card', [
                'background-color' => 'transparent !important',
                'border'           => '0 !important',
                'box-shadow'       => 'none !important',
                'backdrop-filter'  => 'none !important',
            ]);
            $blocks[] = self::rule('.page-anonymous > .flex-fill > .container-tight .main-content-card > .card-body', ['padding' => '0.5rem 0 0']);
            $blocks[] = self::rule('.page-anonymous > .flex-fill > .container-tight .glpi-logo', ['margin-bottom' => '1rem !important']);
            $blocks[] = "@media (max-width: 575.98px) {\n    .page-anonymous > .flex-fill > .container-tight {\n        max-width: 100% !important;\n        padding: 1.5rem 1rem !important;\n    }\n}";
        } elseif ($position !== 'default') {
            [$vertical, $horizontal] = match ($position) {
                'center' => ['middle', 'center'],
                default  => explode('-', $position, 2) + [1 => 'center'],
            };
            $blocks[] = self::rule('.page-anonymous', ['min-height' => '100vh']);
            $blocks[] = self::rule('.page-anonymous > .flex-fill', [
                'margin'          => '0 !important',
                'padding'         => '2rem !important',
                'min-height'      => '100vh',
                'justify-content' => match ($vertical) {
                    'top'    => 'flex-start',
                    'bottom' => 'flex-end',
                    default  => 'center',
                } . ' !important',
                'align-items'     => match ($horizontal) {
                    'left'  => 'flex-start',
                    'right' => 'flex-end',
                    default => 'center',
                } . ' !important',
            ]);
            $blocks[] = self::rule('.page-anonymous > .flex-fill > .container-tight', ['margin' => '0 !important', 'width' => '100%']);
            $blocks[] = "@media (max-width: 575.98px) {\n    .page-anonymous > .flex-fill {\n        padding: 0.75rem !important;\n        align-items: center !important;\n    }\n}";
        }

        if (isset(self::BOX_WIDTHS[$width]) && !str_starts_with($position, 'panel-')) {
            $blocks[] = self::rule('.page-anonymous > .flex-fill > .container-tight', ['max-width' => self::BOX_WIDTHS[$width] . ' !important']);
        }

        if ($narrow) {
            $blocks[] = self::rule('.page-anonymous .main-content-card .row.justify-content-center > .col-md-5', [
                'flex'      => '1 1 100%',
                'width'     => '100%',
                'max-width' => '100%',
            ]);
            $blocks[] = self::rule('.page-anonymous .main-content-card .row.justify-content-center > .col-auto', [
                'flex'       => '1 1 100%',
                'margin-top' => '1rem',
            ]);
            $blocks[] = self::rule('.page-anonymous .main-content-card .plugin_news_alert-login', [
                'width'      => 'auto !important',
                'max-width'  => '100% !important',
                'margin-top' => '0 !important',
            ]);
        } elseif ($width === 'large') {
            $blocks[] = self::rule('.page-anonymous .main-content-card .row.justify-content-center > .col-md-5', [
                'flex'      => '1 1 16rem',
                'width'     => 'auto',
                'max-width' => '26rem',
            ]);
        }

        return $blocks;
    }

    /**
     * Background of the login box (or of the side panel): color, opacity and frosted glass.
     *
     * @return array<string, string>
     */
    private static function boxSurface(Settings $settings): array
    {
        $color   = $settings->get(Settings::LOGIN_BOX_COLOR);
        $opacity = $settings->getInt(Settings::LOGIN_BOX_OPACITY) ?? 100;
        $blur    = $settings->getInt(Settings::LOGIN_BOX_BLUR) ?? 0;
        $panel   = str_starts_with($settings->get(Settings::LOGIN_POSITION), 'panel-');

        $surface = [];
        if ($color !== '' || $opacity < 100 || $panel) {
            $base = $color !== '' ? $color : 'var(--tblr-bg-surface)';
            $surface['background-color'] = ($opacity < 100
                ? sprintf('color-mix(in srgb, %s %d%%, transparent)', $base, $opacity)
                : $base) . ' !important';
        }

        if ($blur > 0) {
            $filter = sprintf('blur(%dpx) saturate(140%%)', $blur);
            $surface['backdrop-filter']         = $filter;
            $surface['-webkit-backdrop-filter'] = $filter;
            $surface['border-color']            = 'rgba(255, 255, 255, 0.3) !important';
            $surface['box-shadow']              = '0 12px 40px rgba(0, 0, 0, 0.28) !important';
        }

        return $surface;
    }

    /**
     * @return array<string, string>
     */
    private static function backgroundFit(string $fit): array
    {
        return match ($fit) {
            'contain' => [
                'background-size'       => 'contain !important',
                'background-position'   => 'center !important',
                'background-repeat'     => 'no-repeat !important',
                'background-attachment' => 'fixed !important',
            ],
            'center' => [
                'background-size'       => 'auto !important',
                'background-position'   => 'center !important',
                'background-repeat'     => 'no-repeat !important',
                'background-attachment' => 'fixed !important',
            ],
            'repeat' => [
                'background-size'       => 'auto !important',
                'background-position'   => 'top left !important',
                'background-repeat'     => 'repeat !important',
                'background-attachment' => 'scroll !important',
            ],
            'stretch' => [
                'background-size'       => '100% 100% !important',
                'background-position'   => 'center !important',
                'background-repeat'     => 'no-repeat !important',
                'background-attachment' => 'fixed !important',
            ],
            default => [
                'background-size'       => 'cover !important',
                'background-position'   => 'center !important',
                'background-repeat'     => 'no-repeat !important',
                'background-attachment' => 'fixed !important',
            ],
        };
    }

    /**
     * Stylesheet of a profile with its images and font inlined as data URIs, for the GLPI
     * maintenance page: while GLPI is in maintenance, every request except static files is
     * answered with the maintenance page, so the plugin cannot serve its files.
     */
    public static function getInlinedCss(int $profile_id): string
    {
        $path = self::getCssPath($profile_id);
        if (!is_file($path)) {
            return '';
        }

        $budget = 6 * 1024 * 1024;
        $css    = Filesystem::read($path);

        return preg_replace_callback(
            '#url\("' . preg_quote(self::BASE_PATH_PLACEHOLDER, '#') . '/plugins/pimpmyglpi/asset/([a-z0-9-]+)/([a-z0-9_.-]+)\?h=[a-f0-9]+"\)#',
            static function (array $matches) use (&$budget): string {
                $scope = Scalar::toString($matches[1] ?? '');
                $slot  = Scalar::toString($matches[2] ?? '');
                $image = ImageSlots::isValidScope($scope) && ImageSlots::isValidSlot($slot, $scope) ? Runtime::getImage($scope, $slot) : null;
                $file  = $image === null ? '' : ImageStore::getPath($scope, $slot, $image['ext']);
                if ($image === null || !is_file($file) || filesize($file) > $budget) {
                    return 'none';
                }

                $budget -= filesize($file);

                return sprintf('url("data:%s;base64,%s")', $image['mime'], base64_encode(Filesystem::read($file)));
            },
            $css,
        );
    }

    /**
     * Custom CSS is written as is in the stylesheet: only NUL bytes and an attempt to close
     * an HTML element are removed (the file is served as text/css, never inlined in HTML).
     */
    public static function sanitizeCustomCss(string $css): string
    {
        $css = str_replace("\0", '', $css);
        $css = preg_replace('#</\s*style[^>]*>?#i', '', $css);

        return trim(mb_substr($css, 0, Settings::CUSTOM_CSS_MAX_LENGTH));
    }

    public static function isLight(string $hex_color): bool
    {
        [$r, $g, $b] = array_map(intval(...), explode(',', self::rgb($hex_color)));
        // Relative luminance (WCAG)
        $channel = static function (int $value): float {
            $c = $value / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);

        return $luminance > 0.4;
    }

    /**
     * Tone of what is behind the login page logo: the background of the page, or the side
     * panel when the login box is a side panel (its color when set, else the palette decides).
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone?: string}> $images
     */
    public static function getLoginLogoTone(Settings $settings, array $images): ?string
    {
        if (str_starts_with($settings->get(Settings::LOGIN_POSITION), 'panel-')) {
            $color = $settings->get(Settings::LOGIN_BOX_COLOR);

            return $color === '' ? null : (self::isLight($color) ? 'light' : 'dark');
        }

        return self::getLoginBackgroundTone($settings, $images);
    }

    /**
     * Tone of the login page background set by the plugin: the background image (its tone is
     * measured when it is uploaded), else the background color. Null: GLPI's own background,
     * which follows the palette.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone?: string}> $images
     */
    public static function getLoginBackgroundTone(Settings $settings, array $images): ?string
    {
        $image_tone = $images[ImageSlots::LOGIN_BACKGROUND]['tone'] ?? '';
        if (isset($images[ImageSlots::LOGIN_BACKGROUND]) && in_array($image_tone, ['light', 'dark'], true)) {
            return $image_tone;
        }

        $color = $settings->get(Settings::LOGIN_BG_COLOR);
        if ($color !== '') {
            return self::isLight($color) ? 'light' : 'dark';
        }

        return isset($images[ImageSlots::LOGIN_BACKGROUND]) ? 'dark' : null;
    }

    /**
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     */
    private static function fontFamily(Profile $profile, array $images): ?string
    {
        $font = $profile->get(Profile::FONT);
        if ($font === 'custom') {
            return isset($images[ImageSlots::FONT])
                ? '"' . self::CUSTOM_FONT_FAMILY . '", ' . self::FONTS['system']
                : null;
        }

        return self::FONTS[$font] ?? null;
    }

    /**
     * @return list<string>
     */
    private static function getCompiledCssFiles(): array
    {
        $directory = self::getDirectory();
        if (!is_dir($directory)) {
            return [];
        }

        return array_values(array_filter(glob($directory . '/theme-*.css'), is_string(...)));
    }

    /**
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     *
     * @return array<string, array{ext: string, hash: string}>
     */
    private static function runtimeImages(array $images): array
    {
        return array_map(
            static fn(array $image): array => ['ext' => $image['ext'], 'hash' => $image['hash']],
            $images,
        );
    }

    /**
     * URL of the first slot that holds an image.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     */
    private static function firstUrl(string $scope, array $images, string ...$slots): ?string
    {
        foreach ($slots as $slot) {
            if (isset($images[$slot])) {
                return self::url($scope, $slot, $images);
            }
        }

        return null;
    }

    private static function colorScope(Profile $profile): string
    {
        return $profile->get(Profile::COLORS_ON_DARK) === '1'
            ? ':root[data-glpi-theme]'
            : ':root[data-glpi-theme-dark="0"]';
    }

    /**
     * Readable text color on the given background.
     */
    private static function contrast(string $hex_color, string $light = '#ffffff'): string
    {
        return self::isLight($hex_color) ? '#1e293b' : $light;
    }

    private static function rgb(string $hex_color): string
    {
        $hex = ltrim($hex_color, '#');

        return implode(', ', [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))]);
    }

    /**
     * Absolute URL. A relative URL in a CSS variable would be resolved against the GLPI
     * stylesheet that uses the variable, not against this one. The base path of GLPI is only
     * known when the stylesheet is served, so a placeholder is written here.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     */
    private static function url(string $scope, string $slot, array $images): string
    {
        return sprintf('url("%s/plugins/pimpmyglpi/asset/%s/%s?h=%s")', self::BASE_PATH_PLACEHOLDER, $scope, $slot, $images[$slot]['hash']);
    }

    /**
     * @param array<string, string> $declarations
     */
    private static function rule(string $selector, array $declarations): string
    {
        $lines = [];
        foreach ($declarations as $property => $value) {
            $lines[] = sprintf('    %s: %s;', $property, $value);
        }

        return $selector . " {\n" . implode("\n", $lines) . "\n}";
    }
}
