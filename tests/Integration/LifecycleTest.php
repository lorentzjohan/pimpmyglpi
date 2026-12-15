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

use Config;
use Entity;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Pimpmyglpi\ColumnWidths;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\Install;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;

use function Safe\json_encode;

/**
 * Plugin integration in GLPI: hooks, settings storage, update and uninstall.
 */
final class LifecycleTest extends IntegrationTestCase
{
    public function testHooksAreRegistered(): void
    {
        global $PLUGIN_HOOKS;

        $this->assertSame('config', $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['pimpmyglpi'] ?? null);
        $this->assertIsCallable($PLUGIN_HOOKS[Hooks::POST_SHOW_TAB]['pimpmyglpi'] ?? null);
        $this->assertArrayHasKey(Entity::class, $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['pimpmyglpi'] ?? []);
    }

    public function testSettingsAndProfilesAreStoredInGlpi(): void
    {
        Settings::save([Settings::LOGIN_TITLE => 'Service desk', Settings::LOGIN_POSITION => 'panel-left']);
        $settings = Settings::load();
        $this->assertSame('Service desk', $settings->get(Settings::LOGIN_TITLE));
        $this->assertSame('panel-left', $settings->get(Settings::LOGIN_POSITION));

        $id      = ProfileRepository::create('Customer B', [Profile::APP_NAME => 'Helpdesk B', Profile::RADIUS => 'square']);
        $profile = ProfileRepository::find($id);
        $this->assertNotNull($profile);
        $this->assertSame('Customer B', $profile->name);
        $this->assertSame('Helpdesk B', $profile->get(Profile::APP_NAME));
        $this->assertSame('square', $profile->get(Profile::RADIUS));
        $this->assertFalse($profile->is_default);
        $this->assertTrue(ProfileRepository::getDefault()->is_default);
    }

    public function testUpdateFromVersion11MovesTheSettingsIntoTheDefaultProfile(): void
    {
        $image = ['ext' => 'png', 'mime' => 'image/png', 'hash' => 'abcdef0123456789', 'width' => 250, 'height' => 138, 'tone' => 'light'];
        Config::setConfigurationValues(Settings::CONTEXT, [
            'app_name'      => 'Legacy helpdesk',
            'primary_color' => '#ea580c',
            'login_card'    => 'glass',
            'custom_css'    => 'a { color: red; }',
            Settings::IMAGES => json_encode(['logo_menu' => $image, 'logo_login' => $image]),
        ]);

        Install::install();

        $default = ProfileRepository::getDefault();
        $this->assertSame('Legacy helpdesk', $default->get(Profile::APP_NAME));
        $this->assertSame('#ea580c', $default->get(Profile::PRIMARY_COLOR));
        $this->assertSame('a { color: red; }', $default->get(Profile::CUSTOM_CSS));
        $this->assertSame(['logo_menu'], array_keys($default->getImages()));

        $settings = Settings::load();
        $this->assertSame(['logo_login'], array_keys($settings->getImages()));
        // The former "Frosted glass" login box
        $this->assertSame('80', $settings->get(Settings::LOGIN_BOX_OPACITY));
        $this->assertSame('14', $settings->get(Settings::LOGIN_BOX_BLUR));

        // The legacy settings are gone, the e-mails are not changed by default.
        $this->assertSame([], Config::getConfigurationValues(Settings::CONTEXT, Settings::LEGACY_KEYS));
        $this->assertSame('0', $settings->get(Settings::NOTIFICATION_APP_NAME));
    }

    public function testDeletedEntityForgetsItsProfile(): void
    {
        $entity = new Entity();
        $id     = (int) $entity->add(['name' => 'PimpMyGLPI temporary', 'entities_id' => 0]);
        ProfileRepository::assign($id, ProfileRepository::getDefault()->id);
        $this->assertNotNull(ProfileRepository::getAssignment($id));

        $this->assertTrue($entity->delete(['id' => $id], true));
        $this->assertNull(ProfileRepository::getAssignment($id));
    }

    public function testColumnWidthsAreSavedForEachUser(): void
    {
        ColumnWidths::set(2, 'Computer', ['1' => 120, '5' => 300]);
        ColumnWidths::set(3, 'Computer', ['1' => 80]);

        $this->assertSame(['1' => 120, '5' => 300], ColumnWidths::get(2, 'Computer'));
        $this->assertSame(['1' => 80], ColumnWidths::get(3, 'Computer'));
        $this->assertSame([], ColumnWidths::get(2, 'Monitor'));

        $this->assertFalse(ColumnWidths::isResizeModeOn(2));
        ColumnWidths::setResizeMode(2, true);
        $this->assertTrue(ColumnWidths::isResizeModeOn(2));

        // Resetting the widths of a list
        ColumnWidths::set(2, 'Computer', []);
        $this->assertSame([], ColumnWidths::get(2, 'Computer'));
    }

    /**
     * The tables themselves are dropped by the uninstall, checked by the "install and clean
     * uninstall" job of the continuous integration (DDL cannot run inside a test transaction).
     */
    public function testUninstallRemovesTheSettingsAndTheFiles(): void
    {
        $this->storeExampleImages(['logo_menu' => 'logo-PimpMyGLPI-250-white.png']);
        ThemeCompiler::compile();
        $default = ProfileRepository::getDefault();
        $this->assertFileExists(ThemeCompiler::getCssPath($default->id));

        Settings::uninstall();
        ImageStore::deleteAll();
        ThemeCompiler::clear();

        $this->assertSame([], Config::getConfigurationValues(Settings::CONTEXT));
        $this->assertFileDoesNotExist(ThemeCompiler::getCssPath($default->id));
        $this->assertFileDoesNotExist(ThemeCompiler::getRuntimePath());
        $this->assertFileDoesNotExist(ImageStore::getPath($default->getScope(), 'logo_menu', 'png'));
    }
}
