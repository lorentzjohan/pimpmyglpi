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

use GlpiPlugin\Pimpmyglpi\CssPresets;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;

use function Safe\file_get_contents;

/**
 * Ready-made CSS of the configuration page: files, content and use as custom CSS.
 */
final class CssPresetsTest extends IntegrationTestCase
{
    public function testEveryPresetIsAvailable(): void
    {
        $presets = CssPresets::getAll();
        $this->assertSame(['christmas', 'halloween', 'easter'], array_column($presets, 'key'));

        foreach ($presets as $preset) {
            $css = $preset['css'];

            // Without the licence header of the source file, starting with the theme title
            $this->assertStringNotContainsString('@license', $css, $preset['key']);
            $this->assertStringStartsWith('/*', $css, $preset['key']);
            $this->assertStringContainsString($preset['marker'], $css, $preset['key']);

            // Usable as is in the custom CSS field
            $this->assertLessThanOrEqual(Settings::CUSTOM_CSS_MAX_LENGTH, mb_strlen($css), $preset['key']);
            $this->assertSame($css, ThemeCompiler::sanitizeCustomCss($css), $preset['key']);
            $this->assertMatchesRegularExpression('/^[\x09\x0A\x0D\x20-\x7E]*$/', $css, $preset['key'] . ': ASCII only');

            // No external resource
            $this->assertDoesNotMatchRegularExpression('/@import|url\(\s*["\']?(https?:)?\/\//i', $css, $preset['key']);
        }
    }

    public function testPresetIsCompiledOnceSaved(): void
    {
        $preset = CssPresets::getAll()[0];
        $profile = $this->updateDefaultProfile([Profile::CUSTOM_CSS => $preset['css']]);

        ThemeCompiler::compile();

        $this->assertStringContainsString($preset['marker'], file_get_contents(ThemeCompiler::getCssPath($profile->id)));
    }

    public function testLicenceHeaderIsRemoved(): void
    {
        $this->assertSame(
            '/* Theme */ a { color: red; }',
            CssPresets::stripLicenceHeader("/**\n * Header\n * @license   GPL-3.0-or-later\n */\n\n/* Theme */ a { color: red; }\n"),
        );
        $this->assertSame(
            '/* Theme */ a { color: red; }',
            CssPresets::stripLicenceHeader("/*!\n * Header\n * @license   GPL-3.0-or-later\n */\n\n/* Theme */ a { color: red; }\n"),
        );
        $this->assertSame('/** Not a licence */ a {}', CssPresets::stripLicenceHeader('/** Not a licence */ a {}'));
        $this->assertSame('', CssPresets::read('missing-file.css'));
    }
}
