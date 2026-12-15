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
use Glpi\Kernel\Kernel;
use Glpi\Plugin\Hooks;
use Glpi\UI\Theme;
use Glpi\UI\ThemeManager;
use Throwable;

/**
 * Applies the compiled customization on every request, without any database query:
 * only `runtime.json` (a few kilobytes) is read.
 *
 * Logged-in pages use the profile of the active entity. Pages shown before the login (login
 * page, password forgotten, errors, maintenance) use the profile of the root entity.
 */
final class Runtime
{
    /** @var array<string, mixed>|null */
    private static ?array $data = null;

    /**
     * Called from `plugin_init_pimpmyglpi()`. Must never throw: an exception raised during a
     * plugin init makes GLPI deactivate the plugin.
     */
    public static function boot(): void
    {
        try {
            $runtime = self::get();
            if ($runtime === []) {
                return;
            }

            self::applyAppName($runtime);

            if (isCommandLine()) {
                return;
            }

            self::applyForcedPalette($runtime);
            self::registerAssets($runtime);
        } catch (Throwable $throwable) {
            global $PHPLOGGER;
            $PHPLOGGER->error(
                sprintf('PimpMyGLPI: customization skipped after an unexpected error: %s', $throwable->getMessage()),
                ['exception' => $throwable],
            );
        }
    }

    /**
     * Runtime data, compiled from the settings on first use when the file is missing.
     *
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }

        $data = self::read();
        if ($data === null) {
            global $DB;
            // Compiled by the web server user only: the console may run as another user (root),
            // whose files the web server could not read. $DB is not set yet while GLPI itself
            // is being installed.
            // @phpstan-ignore instanceof.alwaysTrue
            $can_compile = !isCommandLine() && $DB instanceof DBmysql && $DB->connected
                && $DB->tableExists(ProfileRepository::PROFILES_TABLE);
            $data        = $can_compile ? ThemeCompiler::compile() : [];
        }

        return self::$data = $data;
    }

    public static function reset(): void
    {
        self::$data = null;
    }

    /**
     * Profile used by the current request.
     */
    public static function getCurrentProfileId(): int
    {
        if (isset($_SESSION['glpiID'], $_SESSION['glpiactive_entity'])) {
            return self::getEntityProfileId(Scalar::toInt($_SESSION['glpiactive_entity']));
        }

        return self::getEntityProfileId(0);
    }

    public static function getEntityProfileId(int $entities_id): int
    {
        $runtime  = self::get();
        $entities = $runtime['entities'] ?? [];
        $profile  = is_array($entities) ? ($entities[(string) $entities_id] ?? $entities[$entities_id] ?? null) : null;
        if ($profile !== null && is_array($runtime['profiles'] ?? null) && isset($runtime['profiles'][Scalar::toString($profile)])) {
            return Scalar::toInt($profile);
        }

        // Entity created after the last compilation: the files are compiled again on the
        // next page (see the entity hooks), the "Default" profile is used meanwhile.
        return Scalar::toInt($runtime['default_profile'] ?? 0);
    }

    /**
     * Runtime data of a profile ([] when unknown).
     *
     * @return array<string, mixed>
     */
    public static function getProfile(int $profile_id): array
    {
        $profiles = self::get()['profiles'] ?? null;
        $profile  = is_array($profiles) ? ($profiles[(string) $profile_id] ?? null) : null;
        if (!is_array($profile)) {
            return [];
        }

        $data = [];
        foreach ($profile as $key => $value) {
            $data[(string) $key] = $value;
        }

        return $data;
    }

    /**
     * Image of a scope ("global" or "profile-<id>") registered in the runtime data.
     *
     * @return array{ext: string, mime: string, hash: string}|null
     */
    public static function getImage(string $scope, string $slot): ?array
    {
        if ($scope === ImageSlots::SCOPE_GLOBAL) {
            $images = self::get()['images'] ?? null;
        } elseif (ImageSlots::isValidScope($scope)) {
            $images = self::getProfile((int) substr($scope, strlen('profile-')))['images'] ?? null;
        } else {
            $images = null;
        }

        $image = is_array($images) ? ($images[$slot] ?? null) : null;
        if (!is_array($image)) {
            return null;
        }

        $ext  = Scalar::toString($image['ext'] ?? '');
        $hash = Scalar::toString($image['hash'] ?? '');
        if (!isset(ImageStore::MIME_TYPES[$ext]) || $hash === '') {
            return null;
        }

        return ['ext' => $ext, 'mime' => ImageStore::MIME_TYPES[$ext], 'hash' => $hash];
    }

    /**
     * A string value of the runtime data ("" when missing).
     */
    public static function getString(string $key): string
    {
        return Scalar::toString(self::get()[$key] ?? '');
    }

    public static function getAssetUrl(string $scope, string $slot, string $hash): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        return Scalar::toString($CFG_GLPI['root_doc'] ?? '') . '/plugins/pimpmyglpi/asset/' . rawurlencode($scope) . '/' . rawurlencode($slot) . '?h=' . rawurlencode($hash);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function read(): ?array
    {
        $path = ThemeCompiler::getRuntimePath();
        if (!is_file($path)) {
            return null;
        }

        try {
            $data = json_decode(Filesystem::read($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (!is_array($data) || ($data['version'] ?? null) !== ThemeCompiler::RUNTIME_VERSION) {
            return null;
        }

        $runtime = [];
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $runtime[$key] = $value;
            }
        }

        return $runtime;
    }

    /**
     * Browser tab title and two-factor authentication label (and, only when enabled in the
     * global settings, the footer of the notifications).
     *
     * GLPI uses one value for all of them. By default the name is only applied to the pages
     * themselves: the requests that may generate notifications (forms, AJAX calls, automatic
     * actions, console) keep "GLPI", so that the e-mails are never changed.
     *
     * @param array<string, mixed> $runtime
     */
    private static function applyAppName(array $runtime): void
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        $for_notifications = ($runtime['notification_app_name'] ?? false) === true;
        if (!$for_notifications && !self::isPageRequest()) {
            return;
        }

        $profile_id = isCommandLine()
            ? Scalar::toInt($runtime['default_profile'] ?? 0)
            : self::getCurrentProfileId();
        $app_name   = Scalar::toString(self::getProfile($profile_id)['app_name'] ?? '');
        if ($app_name !== '') {
            $CFG_GLPI['app_name'] = $app_name;
        }
    }

    /**
     * Whether the request displays a page: a GET request that is neither an AJAX call nor the
     * automatic actions run by the browser.
     */
    private static function isPageRequest(): bool
    {
        if (isCommandLine()) {
            return false;
        }

        $method = strtoupper(Scalar::toString($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return false;
        }

        if (strtolower(Scalar::toString($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return false;
        }

        $path = self::getPath();

        return !str_starts_with($path, '/ajax/') && !str_contains($path, '/ajax/') && $path !== '/front/cron.php';
    }

    /**
     * Path of the current request, relative to the GLPI root.
     */
    private static function getPath(): string
    {
        /** @var Kernel|null $kernel */
        global $kernel;

        if (!($kernel instanceof Kernel)) {
            return '';
        }

        return rtrim($kernel->getMainRequest()->getPathInfo(), '/');
    }

    /**
     * @param array<string, mixed> $runtime
     */
    private static function applyForcedPalette(array $runtime): void
    {
        $palette = $runtime['forced_palette'] ?? '';
        if (!is_string($palette) || $palette === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (ThemeManager::getInstance()->getTheme($palette) instanceof Theme) {
            $_SESSION['glpipalette'] = $palette;
        }
    }

    /**
     * Whether the current request displays one of the configuration pages of the plugin.
     */
    private static function isConfigPage(): bool
    {
        return str_starts_with(self::getPath(), '/plugins/pimpmyglpi/config');
    }

    /**
     * @param array<string, mixed> $runtime
     */
    private static function registerAssets(array $runtime): void
    {
        /** @var array<string, array<string, mixed>> $PLUGIN_HOOKS */
        global $PLUGIN_HOOKS;

        $logged     = isset($_SESSION['glpiID']);
        $current_id = self::getCurrentProfileId();
        $root_id    = self::getEntityProfileId(0);
        $current    = self::getProfile($current_id);
        $root       = self::getProfile($root_id);

        // ---- Stylesheets ---------------------------------------------------------------
        $logged_css  = [];
        $current_css = self::stylesheet($current_id, $current);
        if ($current_css !== null) {
            $logged_css[] = $current_css;
        }

        $root_css    = self::stylesheet($root_id, $root);
        $maintenance = self::isMaintenancePage();
        if ($root_css !== null && !$maintenance) {
            $PLUGIN_HOOKS[Hooks::ADD_CSS_ANONYMOUS_PAGE]['pimpmyglpi'] = [$root_css];
        }

        // ---- Header tags and scripts ---------------------------------------------------
        // Scripts go through the GLPI hook, never through a <script> tag of a template: GLPI
        // adds the Content Security Policy nonce to them.
        $tags = self::profileTags($current_id, $current);
        $scripts = [];
        if (self::getImage(ImageSlots::profileScope($current_id), ImageSlots::FAVICON) !== null) {
            $scripts[] = 'js/favicon.js';
        }

        // Footer of the pages, helpdesk search text, column widths: read by the page script.
        if ($logged) {
            $footer      = Scalar::toString($current['footer'] ?? '');
            $placeholder = Scalar::toString($current['placeholder'] ?? '');
            if ($footer !== '') {
                $tags[] = self::meta('pimpmyglpi:footer', $footer);
            }

            if ($placeholder !== '') {
                $tags[] = self::meta('pimpmyglpi:helpdesk-placeholder', $placeholder);
            }

            if (($runtime['column_resize'] ?? false) === true) {
                $tags[] = self::meta('pimpmyglpi:columns', self::getBasePath() . '/plugins/pimpmyglpi/columns');
            }

            if ($footer !== '' || $placeholder !== '' || ($runtime['column_resize'] ?? false) === true) {
                $scripts[]    = 'js/ui.js';
                $logged_css[] = 'css/ui.css';
            }
        }

        if ($logged_css !== []) {
            $PLUGIN_HOOKS[Hooks::ADD_CSS]['pimpmyglpi'] = $logged_css;
        }

        if (self::isConfigPage()) {
            $scripts[] = 'js/config.js';
        }

        if ($scripts !== []) {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['pimpmyglpi'] = $scripts;
        }

        if ($tags !== []) {
            $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['pimpmyglpi'] = $tags;
        }

        // Pages shown before the login: profile of the root entity, texts of the login page.
        $anonymous_tags    = self::profileTags($root_id, $root, $maintenance);
        if ($root_css !== null && $maintenance) {
            // The plugin cannot serve its files during the maintenance: inlined stylesheet,
            // added after the GLPI stylesheets by the page script.
            $anonymous_tags[] = self::meta('pimpmyglpi:stylesheet', 'data:text/css;base64,' . base64_encode(ThemeCompiler::getInlinedCss($root_id)));
        }

        $anonymous_scripts = [];
        if (self::getImage(ImageSlots::profileScope($root_id), ImageSlots::FAVICON) !== null) {
            $anonymous_scripts[] = 'js/favicon.js';
        }

        $needs_script = $root_css !== null && $maintenance;
        $login        = is_array($runtime['login'] ?? null) ? $runtime['login'] : [];
        foreach (['title', 'message', 'footer'] as $text) {
            $value = Scalar::toString($login[$text] ?? '');
            if ($value !== '') {
                $anonymous_tags[] = self::meta('pimpmyglpi:login-' . $text, $value);
                $needs_script     = true;
            }
        }

        if ($needs_script) {
            $anonymous_scripts[] = 'js/ui.js';
        }

        if ($anonymous_scripts !== []) {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT_ANONYMOUS_PAGE]['pimpmyglpi'] = $anonymous_scripts;
        }

        if ($anonymous_tags !== []) {
            $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG_ANONYMOUS_PAGE]['pimpmyglpi'] = $anonymous_tags;
        }
    }

    /**
     * Whether GLPI answers this request with its maintenance page.
     */
    private static function isMaintenancePage(): bool
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        return !empty($CFG_GLPI['maintenance_mode'])
            && empty($_SESSION['glpiskipMaintenance'])
            && !isset($_GET['skipMaintenance']);
    }

    /**
     * Path of the stylesheet of a profile, relative to the plugin, or null without any rule.
     *
     * @param array<string, mixed> $profile
     */
    private static function stylesheet(int $profile_id, array $profile): ?string
    {
        $hash = Scalar::toString($profile['css'] ?? '');

        return $hash === '' ? null : sprintf('stylesheet/%d?h=%s', $profile_id, $hash);
    }

    /**
     * Favicon and theme color of a profile (favicon inlined for the maintenance page).
     *
     * @param array<string, mixed> $profile
     *
     * @return list<array{tag: string, properties: array<string, string>}>
     */
    private static function profileTags(int $profile_id, array $profile, bool $inline = false): array
    {
        $tags    = [];
        $scope   = ImageSlots::profileScope($profile_id);
        $favicon = self::getImage($scope, ImageSlots::FAVICON);
        $file    = $favicon === null ? '' : ImageStore::getPath($scope, ImageSlots::FAVICON, $favicon['ext']);
        if ($favicon !== null && $inline && is_file($file)) {
            $tags[] = [
                'tag'        => 'link',
                'properties' => [
                    'rel'             => 'icon',
                    'type'            => $favicon['mime'],
                    'href'            => 'data:' . $favicon['mime'] . ';base64,' . base64_encode(Filesystem::read($file)),
                    'data-pimpmyglpi' => 'favicon',
                ],
            ];
        } elseif ($favicon !== null && !$inline) {
            // The GLPI favicon is declared after plugins' tags: favicon.js removes it.
            $tags[] = [
                'tag'        => 'link',
                'properties' => [
                    'rel'             => 'icon',
                    'type'            => $favicon['mime'],
                    'href'            => self::getAssetUrl($scope, ImageSlots::FAVICON, $favicon['hash']),
                    'data-pimpmyglpi' => 'favicon',
                ],
            ];
        }

        $theme_color = Scalar::toString($profile['theme_color'] ?? '');
        if ($theme_color !== '' && Settings::normalizeColor($theme_color) === $theme_color) {
            $tags[] = self::meta('theme-color', $theme_color);
        }

        return $tags;
    }

    /**
     * A <meta> tag. GLPI escapes the attribute values.
     *
     * @return array{tag: string, properties: array<string, string>}
     */
    private static function meta(string $name, string $content): array
    {
        return ['tag' => 'meta', 'properties' => ['name' => $name, 'content' => $content]];
    }

    private static function getBasePath(): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        return Scalar::toString($CFG_GLPI['root_doc'] ?? '');
    }
}
