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

use GlpiPlugin\Pimpmyglpi\Filesystem;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\Install;
use GlpiPlugin\Pimpmyglpi\Runtime;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;

/**
 * Plugin install process
 *
 * Only adds what is missing: existing settings, profiles and images are kept on update. From
 * version 1.1 and older, the previous settings become the "Default" profile.
 */
function plugin_pimpmyglpi_install(): bool
{
    Install::install();

    // The theme is compiled again on the next page, by the web server user: the console may run
    // as another user (root), whose files the web server could not read with private permissions.
    ThemeCompiler::clear();
    Runtime::reset();

    return true;
}

/**
 * Plugin uninstall process: settings, profiles, column widths, images and compiled files are
 * removed.
 */
function plugin_pimpmyglpi_uninstall(): bool
{
    Install::uninstall();
    ImageStore::deleteAll();
    Filesystem::removeDirectory(ImageStore::getDirectory());
    ThemeCompiler::clear();
    Filesystem::removeDirectory(ThemeCompiler::getDirectory());
    Runtime::reset();

    return true;
}
