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

/**
 * Ready-made color sets offered in the "Colors" section of a profile. A click fills the color
 * fields of the form; nothing is saved until the profile is saved. An empty color leaves the
 * GLPI color.
 */
final class ColorPresets
{
    /**
     * @return list<array{key: string, label: string, colors: array<string, string>}>
     */
    public static function getAll(): array
    {
        $presets = [
            'ocean'    => [__('Ocean', 'pimpmyglpi'),    '#0e7490', '#64748b', '#0369a1', '#0b2540', '#e0f2fe', ''],
            'forest'   => [__('Forest', 'pimpmyglpi'),   '#15803d', '#6b7280', '#166534', '#14281d', '#dcfce7', ''],
            'sunset'   => [__('Sunset', 'pimpmyglpi'),   '#ea580c', '#78716c', '#c2410c', '#0f172a', '#f1f5f9', ''],
            'graphite' => [__('Graphite', 'pimpmyglpi'), '#334155', '#64748b', '#1e40af', '#111827', '#e5e7eb', ''],
            'berry'    => [__('Berry', 'pimpmyglpi'),    '#be185d', '#6b7280', '#9d174d', '#2a1020', '#fce7f3', ''],
            'lagoon'   => [__('Lagoon', 'pimpmyglpi'),   '#0d9488', '#64748b', '#0f766e', '#073b3a', '#ccfbf1', ''],
            'amber'    => [__('Amber', 'pimpmyglpi'),    '#d97706', '#78716c', '#b45309', '#292524', '#fef3c7', ''],
            'indigo'   => [__('Indigo', 'pimpmyglpi'),   '#4f46e5', '#64748b', '#4338ca', '#1e1b4b', '#e0e7ff', ''],
            'coral'    => [__('Coral', 'pimpmyglpi'),    '#e11d48', '#71717a', '#be123c', '#1f2937', '#ffe4e6', ''],
            'royal'    => [__('Royal', 'pimpmyglpi'),    '#7c3aed', '#6b7280', '#6d28d9', '#2e1065', '#ede9fe', ''],
            'mint'     => [__('Mint', 'pimpmyglpi'),     '#10b981', '#64748b', '#047857', '#f0fdf4', '#14532d', '#ffffff'],
            'sky'      => [__('Sky', 'pimpmyglpi'),      '#0284c7', '#64748b', '#0369a1', '#f0f9ff', '#0c4a6e', '#ffffff'],
        ];

        $all = [];
        foreach ($presets as $key => [$label, $primary, $secondary, $link, $menu, $menu_text, $header]) {
            $all[] = [
                'key'    => $key,
                'label'  => $label,
                'colors' => [
                    Profile::PRIMARY_COLOR   => $primary,
                    Profile::SECONDARY_COLOR => $secondary,
                    Profile::LINK_COLOR      => $link,
                    Profile::MENU_COLOR      => $menu,
                    Profile::MENU_TEXT_COLOR => $menu_text,
                    Profile::HEADER_COLOR    => $header,
                ],
            ];
        }

        return $all;
    }
}
