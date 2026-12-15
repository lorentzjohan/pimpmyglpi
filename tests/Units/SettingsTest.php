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

namespace GlpiPlugin\Pimpmyglpi\Tests\Units;

use Glpi\Form\Form;
use GlpiPlugin\Pimpmyglpi\ColumnWidths;
use GlpiPlugin\Pimpmyglpi\ImageSlots;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private const BASE = ThemeCompiler::BASE_PATH_PLACEHOLDER . '/plugins/pimpmyglpi/asset/';

    public function testColors(): void
    {
        $this->assertSame('#7c3aed', Settings::normalizeColor(' #7C3AED '));
        $this->assertSame('', Settings::normalizeColor(''));
        $this->assertNull(Settings::normalizeColor('#7c3'));
        $this->assertNull(Settings::normalizeColor('red'));
        $this->assertNull(Settings::normalizeColor('#7c3aed;}body{display:none'));
        $this->assertTrue(ThemeCompiler::isLight('#e2e8f0'));
        $this->assertFalse(ThemeCompiler::isLight('#1e1b4b'));
    }

    public function testTexts(): void
    {
        $this->assertSame('My helpdesk', Settings::normalizeAppName("  My\nhelpdesk  "));
        $this->assertSame(Settings::APP_NAME_MAX_LENGTH, mb_strlen(Settings::normalizeAppName(str_repeat('é', 200))));
        $this->assertSame(Settings::TEXT_MAX_LENGTH, mb_strlen(Settings::normalizeText(str_repeat('a', 400))));
        $this->assertSame(Profile::NAME_MAX_LENGTH, mb_strlen(Profile::normalizeName(str_repeat('b', 400))));
    }

    public function testNumbers(): void
    {
        $this->assertSame('', Settings::normalizeInt(Settings::LOGIN_LOGO_WIDTH, ' '));
        $this->assertSame('250', Settings::normalizeInt(Settings::LOGIN_LOGO_WIDTH, '250'));
        $this->assertNull(Settings::normalizeInt(Settings::LOGIN_LOGO_WIDTH, '5000'));
        $this->assertNull(Settings::normalizeInt(Settings::LOGIN_BOX_OPACITY, '-1'));
        $this->assertNull(Settings::normalizeInt(Settings::LOGIN_BOX_BLUR, '1e3'));
        $this->assertSame(30, Settings::fromArray([Settings::LOGIN_BOX_BLUR => '99'])->getInt(Settings::LOGIN_BOX_BLUR));
        $this->assertNull(Settings::fromArray([])->getInt(Settings::LOGIN_LOGO_HEIGHT));
    }

    public function testSlots(): void
    {
        $this->assertTrue(ImageSlots::isValidSlot('logo_menu'));
        $this->assertTrue(ImageSlots::isValidSlot('palette.auror.logo_menu'));
        $this->assertFalse(ImageSlots::isValidSlot('palette.auror.favicon'));
        $this->assertFalse(ImageSlots::isValidSlot('palette.../.logo_menu'));
        $this->assertFalse(ImageSlots::isValidSlot('../../config/config_db'));
        $this->assertSame(['base' => 'logo_login', 'palette' => 'darker'], ImageSlots::parse('palette.darker.logo_login'));

        // Login page images are global, the others belong to a profile.
        $this->assertTrue(ImageSlots::isValidSlot(ImageSlots::LOGIN_BACKGROUND, ImageSlots::SCOPE_GLOBAL));
        $this->assertTrue(ImageSlots::isValidSlot('palette.darker.logo_login', ImageSlots::SCOPE_GLOBAL));
        $this->assertFalse(ImageSlots::isValidSlot(ImageSlots::FAVICON, ImageSlots::SCOPE_GLOBAL));
        $this->assertTrue(ImageSlots::isValidSlot(ImageSlots::FAVICON, ImageSlots::profileScope(3)));
        $this->assertTrue(ImageSlots::isValidSlot(ImageSlots::FONT, ImageSlots::profileScope(3)));
        $this->assertFalse(ImageSlots::isValidSlot('palette.darker.logo_login', ImageSlots::profileScope(3)));
        $this->assertTrue(ImageSlots::isValidScope('profile-12'));
        $this->assertFalse(ImageSlots::isValidScope('profile-0'));
        $this->assertFalse(ImageSlots::isValidScope('../global'));
    }

    public function testSvgSanitizer(): void
    {
        $this->assertTrue(ImageStore::isSafeSvg('<svg xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="g"/></defs><rect fill="url(#g)"/></svg>'));
        $this->assertFalse(ImageStore::isSafeSvg('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
        $this->assertFalse(ImageStore::isSafeSvg('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'));
        $this->assertFalse(ImageStore::isSafeSvg('<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect/></a></svg>'));
        $this->assertFalse(ImageStore::isSafeSvg('<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.com/x.png"/></svg>'));
        $this->assertFalse(ImageStore::isSafeSvg('<!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'));
        $this->assertFalse(ImageStore::isSafeSvg('<svg xmlns="http://www.w3.org/2000/svg"><style>@import url(https://example.com/a.css);</style></svg>'));
        $this->assertFalse(ImageStore::isSafeSvg('<html><body>not an svg</body></html>'));
    }

    /**
     * @param array<string, string> $values
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     */
    private function profile(array $values = [], array $images = []): Profile
    {
        return Profile::fromArray(4, 'Test', false, $values + [Profile::IMAGES => json_encode($images, JSON_THROW_ON_ERROR)]);
    }

    /**
     * @return array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}
     */
    private function image(string $hash, string $tone = '', string $ext = 'png'): array
    {
        return ['ext' => $ext, 'mime' => ImageStore::MIME_TYPES[$ext], 'hash' => $hash, 'width' => 250, 'height' => 138, 'tone' => $tone];
    }

    public function testCssGeneration(): void
    {
        $this->assertSame('', ThemeCompiler::buildCss($this->profile()));
        $this->assertSame('', ThemeCompiler::buildLoginCss(Settings::fromArray([]), []));

        $css = ThemeCompiler::buildCss($this->profile(
            [
                Profile::PRIMARY_COLOR   => '#7c3aed',
                Profile::SECONDARY_COLOR => '#64748b',
                Profile::LINK_COLOR      => '#0369a1',
                Profile::HEADER_COLOR    => '#0f172a',
                Profile::RADIUS          => 'square',
            ],
            ['logo_menu' => $this->image('abcdef0123456789'), 'palette.auror.logo_menu' => $this->image('abcdef0123456789')],
        ));
        $this->assertStringContainsString('--glpi-logo: url("' . self::BASE . 'profile-4/logo_menu?h=abcdef0123456789")', $css);
        $this->assertStringContainsString(':root[data-glpi-theme="auror"]', $css);
        $this->assertStringContainsString(':root[data-glpi-theme-dark="0"]', $css);
        $this->assertStringContainsString('--tblr-primary-rgb: 124, 58, 237', $css);
        $this->assertStringContainsString('--tblr-secondary: #64748b', $css);
        $this->assertStringContainsString('--tblr-link-color-rgb: 3, 105, 161', $css);
        $this->assertStringContainsString('header.navbar[data-testid="main-header"]:not(.topbar)', $css);
        $this->assertStringContainsString('--tblr-border-radius: 0', $css);
    }

    public function testCustomFont(): void
    {
        // Without its file, the custom font is ignored.
        $this->assertSame('', ThemeCompiler::buildCss($this->profile([Profile::FONT => 'custom'])));

        $css = ThemeCompiler::buildCss($this->profile([Profile::FONT => 'custom'], [ImageSlots::FONT => $this->image('0123456789abcdef', '', 'woff2')]));
        $this->assertStringContainsString('@font-face', $css);
        $this->assertStringContainsString('format("woff2")', $css);
        $this->assertStringContainsString('--tblr-body-font-family: "' . ThemeCompiler::CUSTOM_FONT_FAMILY . '"', $css);
    }

    public function testHelpdeskHomePage(): void
    {
        $css = ThemeCompiler::buildCss($this->profile(
            [
                Profile::HELPDESK_HIDE_ILLUSTRATIONS => '1',
                Profile::HELPDESK_BG_COLOR           => '#7c2d12',
                Profile::HELPDESK_TITLE_COLOR        => '#ffffff',
                Profile::HELPDESK_SEARCH_COLOR       => '#1e293b',
            ],
            [ImageSlots::HELPDESK_BACKGROUND => $this->image('fedcba9876543210', 'dark', 'jpg')],
        ));
        $this->assertStringContainsString('.helpdesk-home-container .search-banner .scene', $css);
        $this->assertStringContainsString('--glpi-helpdesk-header: #7c2d12', $css);
        $this->assertStringContainsString('profile-4/helpdesk_background?h=fedcba9876543210', $css);
        $this->assertStringContainsString('.home-search::placeholder', $css);
    }

    public function testLoginLogoFollowsTheBackground(): void
    {
        $logos = [
            ImageSlots::LOGO_LOGIN      => $this->image('aaaaaaaaaaaaaaaa'),
            ImageSlots::LOGO_LOGIN_DARK => $this->image('bbbbbbbbbbbbbbbb'),
        ];

        // No background set by the plugin: GLPI's palette-based choice.
        $css = ThemeCompiler::buildLoginCss(Settings::fromArray([]), $logos);
        $this->assertStringContainsString('--glpi-logo-dark-login: url("' . self::BASE . 'global/logo_login?h=aaaaaaaaaaaaaaaa")', $css);
        $this->assertStringContainsString('--glpi-logo-light-login: url("' . self::BASE . 'global/logo_login_dark?h=bbbbbbbbbbbbbbbb")', $css);

        // Dark background image: the logo for a dark background everywhere.
        $images = $logos + [ImageSlots::LOGIN_BACKGROUND => $this->image('cccccccccccccccc', 'dark')];
        $this->assertSame('dark', ThemeCompiler::getLoginBackgroundTone(Settings::fromArray([]), $images));
        $css = ThemeCompiler::buildLoginCss(Settings::fromArray([]), $images);
        $this->assertStringContainsString('--glpi-logo-dark-login: url("' . self::BASE . 'global/logo_login_dark?h=bbbbbbbbbbbbbbbb")', $css);
        $this->assertStringNotContainsString('global/logo_login?h=', $css);

        // Light background color: the logo for a light background everywhere.
        $settings = Settings::fromArray([Settings::LOGIN_BG_COLOR => '#f1f5f9']);
        $this->assertSame('light', ThemeCompiler::getLoginBackgroundTone($settings, $logos));
        $css = ThemeCompiler::buildLoginCss($settings, $logos);
        $this->assertStringContainsString('--glpi-logo-light-login: url("' . self::BASE . 'global/logo_login?h=aaaaaaaaaaaaaaaa")', $css);
        $this->assertStringNotContainsString('global/logo_login_dark?h=', $css);

        // Side panel: the logo is on the panel, whatever the background of the page.
        $panel = Settings::fromArray([Settings::LOGIN_POSITION => 'panel-left']);
        $this->assertNull(ThemeCompiler::getLoginLogoTone($panel, $images));
        $panel = Settings::fromArray([Settings::LOGIN_POSITION => 'panel-left', Settings::LOGIN_BOX_COLOR => '#ffffff']);
        $this->assertSame('light', ThemeCompiler::getLoginLogoTone($panel, $images));

        // A single variant is used for both backgrounds.
        $css = ThemeCompiler::buildLoginCss(Settings::fromArray([]), [ImageSlots::LOGO_LOGIN_DARK => $this->image('bbbbbbbbbbbbbbbb')]);
        $this->assertStringContainsString('--glpi-logo-dark-login: url("' . self::BASE . 'global/logo_login_dark?h=bbbbbbbbbbbbbbbb")', $css);
    }

    public function testLoginBoxLayout(): void
    {
        $css = ThemeCompiler::buildLoginCss(Settings::fromArray([
            Settings::LOGIN_POSITION    => 'bottom-right',
            Settings::LOGIN_BOX_WIDTH   => 'small',
            Settings::LOGIN_BOX_OPACITY => '70',
            Settings::LOGIN_BOX_BLUR    => '12',
        ]), []);
        $this->assertStringContainsString('justify-content: flex-end !important', $css);
        $this->assertStringContainsString('align-items: flex-end !important', $css);
        $this->assertStringContainsString('max-width: 24rem !important', $css);
        $this->assertStringContainsString('color-mix(in srgb, var(--tblr-bg-surface) 70%, transparent)', $css);
        $this->assertStringContainsString('blur(12px)', $css);
        // Narrow box: what plugins show next to the form goes under it.
        $this->assertStringContainsString('.plugin_news_alert-login', $css);

        $css = ThemeCompiler::buildLoginCss(Settings::fromArray([Settings::LOGIN_POSITION => 'panel-right']), []);
        $this->assertStringContainsString('align-items: flex-end !important', $css);
        $this->assertStringContainsString('min-height: 100vh', $css);
    }

    public function testLightMenuUsesTheLogosForLightMenus(): void
    {
        $css = ThemeCompiler::buildCss($this->profile([Profile::MENU_COLOR => '#e2e8f0'], [
            ImageSlots::LOGO_MENU       => $this->image('aaaaaaaaaaaaaaaa'),
            ImageSlots::LOGO_MENU_LIGHT => $this->image('dddddddddddddddd'),
        ]));
        $this->assertStringContainsString(':root[data-glpi-theme-dark="0"] {' . "\n" . '    --glpi-logo: url("' . self::BASE . 'profile-4/logo_menu_light?h=dddddddddddddddd")', $css);

        // Without any custom logo: GLPI's dark logos.
        $css = ThemeCompiler::buildCss($this->profile([Profile::MENU_COLOR => '#e2e8f0']));
        $this->assertStringContainsString('--glpi-logo: var(--glpi-logo-dark)', $css);
        $this->assertStringContainsString('--glpi-logo-reduced: var(--glpi-logo-dark-reduced)', $css);
    }

    public function testCustomCssCannotCloseAnElement(): void
    {
        $this->assertSame('a{color:red}', ThemeCompiler::sanitizeCustomCss("</style>a{color:red}\0"));
    }

    public function testProfilesAreInheritedAlongTheEntityTree(): void
    {
        // 0 -> 1 -> 3, 0 -> 2 -> 4; entity 1 chose profile 7.
        $parents  = [0 => null, 1 => 0, 2 => 0, 3 => 1, 4 => 2];
        $resolved = ProfileRepository::resolve($parents, [1 => 7], 1);
        $this->assertSame([0 => 1, 1 => 7, 2 => 1, 3 => 7, 4 => 1], $resolved);

        // The root entity can choose another profile than the "Default" one.
        $this->assertSame([0 => 9, 1 => 7, 2 => 9, 3 => 7, 4 => 9], ProfileRepository::resolve($parents, [0 => 9, 1 => 7], 1));

        // A broken tree never loops.
        $this->assertSame([5 => 1, 6 => 1], ProfileRepository::resolve([5 => 6, 6 => 5], [], 1));
    }

    public function testColumnWidths(): void
    {
        $this->assertSame(['1' => 40, '5' => 2000, '7' => 123], ColumnWidths::normalize(['1' => 3, '5' => 99999, '7' => '123.4', 'x' => 50, '9' => 'wide']));
        $this->assertTrue(ColumnWidths::isValidItemtype('Computer'));
        $this->assertTrue(ColumnWidths::isValidItemtype(Form::class));
        $this->assertFalse(ColumnWidths::isValidItemtype('../Computer'));
        $this->assertFalse(ColumnWidths::isValidItemtype(''));
    }
}
