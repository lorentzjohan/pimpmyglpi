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

namespace GlpiPlugin\Pimpmyglpi\Tests\Integration;

use Entity;
use GlpiPlugin\Pimpmyglpi\ImageSlots;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Runtime;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;

use function Safe\file_get_contents;

/**
 * Compiled theme (stylesheets and runtime data) and what GLPI reads on every page.
 */
final class ThemeTest extends IntegrationTestCase
{
    public function testCompiledThemeIsWrittenAndReadBack(): void
    {
        $images = $this->storeExampleImages([
            ImageSlots::LOGO_MENU => 'logo-PimpMyGLPI-250-white.png',
            ImageSlots::FAVICON   => 'favicon.ico',
        ]);
        $default = $this->updateDefaultProfile([
            Profile::APP_NAME      => 'Helpdesk Example',
            Profile::PRIMARY_COLOR => '#7c3aed',
        ]);
        Settings::save([Settings::FORCED_PALETTE => 'darker']);

        $runtime = ThemeCompiler::compile();

        $css_path = ThemeCompiler::getCssPath($default->id);
        $this->assertFileExists($css_path);
        $this->assertSame(0o640, self::permissions($css_path));
        $this->assertSame(0o640, self::permissions(ThemeCompiler::getRuntimePath()));

        $css = file_get_contents($css_path);
        $this->assertStringContainsString('--tblr-primary: #7c3aed', $css);
        $this->assertStringContainsString(
            '--glpi-logo: url("' . ThemeCompiler::BASE_PATH_PLACEHOLDER . '/plugins/pimpmyglpi/asset/' . $default->getScope() . '/logo_menu?h=' . $images[ImageSlots::LOGO_MENU]['hash'] . '")',
            $css,
        );

        // What every page reads, without any database query
        Runtime::reset();
        $this->assertSame($runtime, Runtime::get());
        $this->assertSame('darker', Runtime::getString('forced_palette'));
        $this->assertSame($default->id, Runtime::getEntityProfileId(0));
        $this->assertSame('Helpdesk Example', Runtime::getProfile($default->id)['app_name'] ?? null);
        $this->assertSame(
            ['ext' => 'ico', 'mime' => 'image/x-icon', 'hash' => $images[ImageSlots::FAVICON]['hash']],
            Runtime::getImage($default->getScope(), ImageSlots::FAVICON),
        );
        $this->assertNull(Runtime::getImage(ImageSlots::SCOPE_GLOBAL, ImageSlots::LOGIN_BACKGROUND));
    }

    public function testEachEntityUsesItsProfile(): void
    {
        $default = ProfileRepository::getDefault();
        $other   = ProfileRepository::create('Customer A', [Profile::PRIMARY_COLOR => '#0d9488', Profile::APP_NAME => 'Customer A']);

        $entity = new Entity();
        $parent = (int) $entity->add(['name' => 'PimpMyGLPI parent', 'entities_id' => 0]);
        $child  = (int) $entity->add(['name' => 'PimpMyGLPI child', 'entities_id' => $parent]);
        $this->assertGreaterThan(0, $child);
        // The tree itself, whatever the rights of the test session on the new entities.
        global $DB;
        $DB->update('glpi_entities', ['entities_id' => $parent], ['id' => $child]);

        ProfileRepository::assign($parent, $other);
        ThemeCompiler::compile();
        Runtime::reset();

        $this->assertSame($default->id, Runtime::getEntityProfileId(0));
        $this->assertSame($other, Runtime::getEntityProfileId($parent));
        // The child entity inherits the profile of its parent.
        $this->assertSame($other, Runtime::getEntityProfileId($child));
        $this->assertStringContainsString('#0d9488', file_get_contents(ThemeCompiler::getCssPath($other)));

        // Back to the inheritance: the "Default" profile.
        ProfileRepository::assign($parent, null);
        ThemeCompiler::compile();
        Runtime::reset();
        $this->assertSame($default->id, Runtime::getEntityProfileId($child));

        // A deleted profile: its stylesheet goes too.
        ProfileRepository::delete($other);
        ThemeCompiler::compile();
        $this->assertFileDoesNotExist(ThemeCompiler::getCssPath($other));
    }

    public function testLoginLogoFollowsTheBackgroundImage(): void
    {
        $images = $this->storeExampleImages([
            ImageSlots::LOGO_LOGIN       => 'logo-PimpMyGLPI-250-black.png',
            ImageSlots::LOGO_LOGIN_DARK  => 'logo-PimpMyGLPI-250-white.png',
            ImageSlots::LOGIN_BACKGROUND => 'login-background.jpg',
        ]);
        ThemeCompiler::compile();

        // Dark background image: the logo for a dark background on every palette.
        $css       = file_get_contents(ThemeCompiler::getCssPath(ProfileRepository::getDefault()->id));
        $dark_logo = 'global/logo_login_dark?h=' . $images[ImageSlots::LOGO_LOGIN_DARK]['hash'];
        $this->assertStringContainsString('--glpi-logo-dark-login: url("' . ThemeCompiler::BASE_PATH_PLACEHOLDER . '/plugins/pimpmyglpi/asset/' . $dark_logo, $css);
        $this->assertStringContainsString('--glpi-logo-light-login: url("' . ThemeCompiler::BASE_PATH_PLACEHOLDER . '/plugins/pimpmyglpi/asset/' . $dark_logo, $css);

        // The maintenance page gets the same stylesheet with the images inlined.
        $inlined = ThemeCompiler::getInlinedCss(ProfileRepository::getDefault()->id);
        $this->assertStringContainsString('url("data:image/png;base64,', $inlined);
        $this->assertStringNotContainsString(ThemeCompiler::BASE_PATH_PLACEHOLDER, $inlined);
    }

    public function testDefaultSettingsKeepTheGlpiAppearance(): void
    {
        $runtime = ThemeCompiler::compile();
        $default = ProfileRepository::getDefault();

        $this->assertSame('', file_get_contents(ThemeCompiler::getCssPath($default->id)));
        $this->assertSame('', Runtime::getProfile($default->id)['css'] ?? null);
        $this->assertSame('', Runtime::getProfile($default->id)['app_name'] ?? null);
        $this->assertFalse($runtime['notification_app_name']);
    }
}
