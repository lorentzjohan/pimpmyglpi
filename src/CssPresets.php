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

use Plugin;

use function Safe\file_get_contents;

/**
 * Ready-made CSS offered under the "CSS rules" field of the configuration page.
 *
 * The files are in resources/css-presets/. Their licence header is only for the source code:
 * it is not inserted into the CSS rules.
 */
final class CssPresets
{
    /**
     * @return list<array{key: string, label: string, description: string, icon: string, file: string, marker: string}>
     */
    public static function getDefinitions(): array
    {
        return [
            [
                'key'         => 'christmas',
                'label'       => __('Christmas', 'pimpmyglpi'),
                'description' => __('Snow on the sides of every page and Santa Claus next to the logos.', 'pimpmyglpi'),
                'icon'        => 'ti-christmas-tree',
                'file'        => 'christmas.css',
                'marker'      => 'Christmas theme for PimpMyGLPI',
            ],
            [
                'key'         => 'halloween',
                'label'       => __('Halloween', 'pimpmyglpi'),
                'description' => __('Bats and embers on the sides of every page, a pumpkin in a witch hat next to the logos.', 'pimpmyglpi'),
                'icon'        => 'ti-pumpkin-scary',
                'file'        => 'halloween.css',
                'marker'      => 'Halloween theme for PimpMyGLPI',
            ],
            [
                'key'         => 'easter',
                'label'       => __('Easter', 'pimpmyglpi'),
                'description' => __('Pastel eggs on the sides of every page and a bunny next to the logos.', 'pimpmyglpi'),
                'icon'        => 'ti-egg',
                'file'        => 'easter.css',
                'marker'      => 'Easter theme for PimpMyGLPI',
            ],
        ];
    }

    /**
     * Ready-made CSS with their content, for the configuration page.
     *
     * @return list<array{key: string, label: string, description: string, icon: string, file: string, marker: string, css: string}>
     */
    public static function getAll(): array
    {
        $presets = [];
        foreach (self::getDefinitions() as $preset) {
            $css = self::read($preset['file']);
            if ($css !== '') {
                $presets[] = $preset + ['css' => $css];
            }
        }

        return $presets;
    }

    public static function getPath(string $file): string
    {
        return Plugin::getPhpDir('pimpmyglpi') . '/resources/css-presets/' . basename($file);
    }

    /**
     * Content of a ready-made CSS, without the licence header of the file ("" when missing).
     */
    public static function read(string $file): string
    {
        $path = self::getPath($file);
        if (!is_file($path)) {
            return '';
        }

        return self::stripLicenceHeader(file_get_contents($path));
    }

    public static function stripLicenceHeader(string $css): string
    {
        $css = ltrim($css);
        // CSS licence headers start with "/*!" (kept by minifiers), PHP ones with "/**"
        if (str_starts_with($css, '/*')) {
            $end = strpos($css, '*/');
            if ($end !== false && str_contains(substr($css, 0, $end), '@license')) {
                $css = substr($css, $end + 2);
            }
        }

        return trim($css);
    }
}
