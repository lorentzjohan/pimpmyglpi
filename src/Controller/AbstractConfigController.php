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

namespace GlpiPlugin\Pimpmyglpi\Controller;

use Config;
use Glpi\Controller\AbstractController;
use Glpi\UI\ThemeManager;
use GlpiPlugin\Pimpmyglpi\GlpiCompat;
use GlpiPlugin\Pimpmyglpi\ImageSlots;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\ImageValidationException;
use GlpiPlugin\Pimpmyglpi\Runtime;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;
use Session;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Shared parts of the configuration pages: access checks, uploads, compilation.
 *
 * Same protections as the GLPI setup pages: "Setup > General" update right, recent
 * re-authentication (GLPI 12), CSRF checked by GLPI (form token on GLPI 11, headers on GLPI 12).
 */
abstract class AbstractConfigController extends AbstractController
{
    /** GLPI images shown as "current" when a slot is not customized. */
    protected const DEFAULT_IMAGES = [
        ImageSlots::FAVICON                 => '/pics/favicon.ico',
        ImageSlots::LOGO_MENU               => '/pics/logos/logo-GLPI-100-white.png',
        ImageSlots::LOGO_MENU_LIGHT         => '/pics/logos/logo-GLPI-100-black.png',
        ImageSlots::LOGO_MENU_REDUCED       => '/pics/logos/logo-G-100-white.png',
        ImageSlots::LOGO_MENU_REDUCED_LIGHT => '/pics/logos/logo-G-100-black.png',
        ImageSlots::LOGO_LOGIN              => '/pics/logos/logo-GLPI-250-black.png',
        ImageSlots::LOGO_LOGIN_DARK         => '/pics/logos/logo-GLPI-250-white.png',
    ];

    protected function checkAccess(): void
    {
        Session::checkRight(Config::$rightname, UPDATE);
        GlpiCompat::checkConfigReAuthentication();
    }

    protected function compile(): void
    {
        ThemeCompiler::compile();
        Runtime::reset();
    }

    protected function reportFailure(Throwable $e): void
    {
        global $PHPLOGGER;
        $PHPLOGGER->error(sprintf('PimpMyGLPI: %s', $e->getMessage()), ['exception' => $e]);
        Session::addMessageAfterRedirect(
            __s('The changes could not be saved: check that GLPI can write in its files directory.', 'pimpmyglpi'),
            false,
            ERROR,
        );
    }

    /**
     * @param list<string> $errors
     */
    protected function reportErrors(array $errors): void
    {
        foreach (array_unique($errors) as $error) {
            Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
        }

        Session::addMessageAfterRedirect(__s('Nothing was saved.', 'pimpmyglpi'), false, ERROR);
    }

    /**
     * @return array<string, array{name: string, dark: bool}>
     */
    protected function getPalettes(): array
    {
        $palettes = [];
        foreach (ThemeManager::getInstance()->getAllThemes() as $theme) {
            if (ImageSlots::isValidPaletteKey($theme->getKey())) {
                $palettes[$theme->getKey()] = ['name' => $theme->getName(), 'dark' => $theme->isDarkTheme()];
            }
        }

        uasort($palettes, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $palettes;
    }

    /**
     * Palettes as options of a drop-down list.
     *
     * @param array<string, array{name: string, dark: bool}> $palettes
     *
     * @return array<string, string>
     */
    protected function getPaletteOptions(array $palettes): array
    {
        $options = [];
        foreach ($palettes as $key => $palette) {
            $options[$key] = $palette['name'] . ($palette['dark'] ? ' (' . __('dark', 'pimpmyglpi') . ')' : '');
        }

        return $options;
    }

    /**
     * Validates the uploaded files of a scope and the images to remove. Nothing is written.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images Current images
     * @param array<string, string>                        $labels   Slot => label, for the error messages
     * @param array<string, array{name: string, dark: bool}> $palettes
     * @param list<string>                                 $errors   Filled with the problems found
     *
     * @return array{validated: array<string, array{0: string, 1: array{ext: string, width: int, height: int}}>, delete: list<string>}
     */
    protected function collectUploads(Request $request, string $scope, array $images, array $labels, array $palettes, array &$errors): array
    {
        $input     = $this->input($request);
        $to_delete = [];
        foreach ((array) ($input['delete'] ?? []) as $slot) {
            if (is_string($slot) && isset($images[$slot])) {
                $to_delete[] = $slot;
            }
        }

        $uploads = [];
        foreach (ImageSlots::getScopeSlots($scope) as $slot) {
            $uploads[$slot] = $request->files->get($slot);
        }

        $palette_key = $this->string($input, 'palette_key');
        foreach (ImageSlots::getPaletteLogos($scope) as $logo) {
            $file = $request->files->get('palette_' . $logo);
            if ($file instanceof UploadedFile) {
                if (!isset($palettes[$palette_key])) {
                    $errors[] = __('Choose the palette the logos are for.', 'pimpmyglpi');
                    break;
                }

                $uploads[ImageSlots::paletteSlot($palette_key, $logo)] = $file;
            }
        }

        $validated = [];
        foreach ($uploads as $slot => $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $parsed = ImageSlots::parse($slot);
            $label  = $labels[$parsed['base'] ?? ''] ?? $slot;
            if (($parsed['palette'] ?? null) !== null) {
                $label .= ' (' . ($palettes[$parsed['palette']]['name'] ?? $parsed['palette']) . ')';
            }

            if (!$file->isValid()) {
                $errors[] = sprintf(__('%1$s: the upload failed (%2$s).', 'pimpmyglpi'), $label, $this->uploadError($file->getError()));
                continue;
            }

            try {
                $validated[$slot] = [$file->getPathname(), ImageStore::validateFile($slot, $file->getPathname())];
            } catch (ImageValidationException $e) {
                $errors[] = sprintf('%s: %s', $label, $e->getMessage());
            }
        }

        return ['validated' => $validated, 'delete' => $to_delete];
    }

    /**
     * Writes the validated uploads and removes the images to remove.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     * @param array{validated: array<string, array{0: string, 1: array{ext: string, width: int, height: int}}>, delete: list<string>} $uploads
     *
     * @return array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}>
     */
    protected function applyUploads(string $scope, array $images, array $uploads): array
    {
        foreach ($uploads['delete'] as $slot) {
            ImageStore::delete($scope, $slot);
            unset($images[$slot]);
        }

        foreach ($uploads['validated'] as $slot => [$path, $info]) {
            $images[$slot] = ImageStore::store($scope, $slot, $path, $info);
        }

        ksort($images);

        return $images;
    }

    /**
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     *
     * @return array{url: string, width: int, height: int, ext: string, tone: string}|null
     */
    protected function describeImage(string $scope, string $slot, array $images): ?array
    {
        if (!isset($images[$slot])) {
            return null;
        }

        return [
            'url'    => Runtime::getAssetUrl($scope, $slot, $images[$slot]['hash']),
            'width'  => $images[$slot]['width'],
            'height' => $images[$slot]['height'],
            'ext'    => strtoupper($images[$slot]['ext']),
            'tone'   => $images[$slot]['tone'],
        ];
    }

    /**
     * Constraints, current image and GLPI default of a slot, for the configuration page.
     *
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     *
     * @return array<string, mixed>
     */
    protected function describeSlot(string $scope, string $slot, array $images): array
    {
        $definition = ImageSlots::getDefinition($slot);

        return [
            'formats'  => strtoupper(implode(', ', $definition['types'])),
            'accept'   => ImageSlots::getAcceptAttribute($slot),
            'max_size' => $definition['max_size'],
            'image'    => $this->describeImage($scope, $slot, $images),
            'default'  => self::DEFAULT_IMAGES[$slot] ?? null,
        ];
    }

    /**
     * Groups of images with their variants, completed for the template.
     *
     * @param array<string, array{label: string, help: string, variants: list<array{slot: string, label: string, note: string, background: string}>}> $groups
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     *
     * @return list<array<string, mixed>>
     */
    protected function describeGroups(string $scope, array $groups, array $images): array
    {
        $described = [];
        foreach ($groups as $key => $group) {
            $variants = [];
            foreach ($group['variants'] as $variant) {
                $variants[] = $variant + $this->describeSlot($scope, $variant['slot'], $images);
            }

            $described[] = ['key' => $key, 'variants' => $variants] + $group;
        }

        return $described;
    }

    /**
     * Logos set for single palettes, for the table of the configuration page.
     *
     * @param array<string, array{name: string, dark: bool}> $palettes
     * @param array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}> $images
     *
     * @return list<array<string, mixed>>
     */
    protected function describePaletteImages(string $scope, array $palettes, array $images): array
    {
        $rows = [];
        foreach ($palettes as $key => $palette) {
            $logos = [];
            foreach (ImageSlots::getPaletteLogos($scope) as $logo) {
                $logos[$logo] = $this->describeImage($scope, ImageSlots::paletteSlot($key, $logo), $images);
            }

            if (array_filter($logos) !== []) {
                $rows[] = ['key' => $key, 'name' => $palette['name'], 'dark' => $palette['dark'], 'logos' => $logos];
            }
        }

        return $rows;
    }

    /**
     * Labels used in the error messages.
     *
     * @param array<string, array{label: string, help: string, variants: list<array{slot: string, label: string, note: string, background: string}>}> $groups
     *
     * @return array<string, string>
     */
    protected function getSlotLabels(array $groups): array
    {
        $labels = [];
        foreach ($groups as $group) {
            foreach ($group['variants'] as $variant) {
                $labels[$variant['slot']] = $group['label'] . ($variant['label'] !== '' ? ' (' . $variant['label'] . ')' : '');
            }
        }

        return $labels;
    }

    protected function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __('file too large for the server', 'pimpmyglpi'),
            UPLOAD_ERR_PARTIAL                        => __('file partially received', 'pimpmyglpi'),
            default                                   => __('server error', 'pimpmyglpi'),
        };
    }

    /**
     * Fields of the submitted form.
     *
     * @return array<string, mixed>
     */
    protected function input(Request $request): array
    {
        $input = [];
        foreach ($request->request->all() as $key => $value) {
            $input[(string) $key] = $value;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function string(array $input, string $key): string
    {
        $value = $input[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function bool(array $input, string $key): bool
    {
        return in_array($input[$key] ?? '0', ['1', 'on', 'true'], true);
    }

    /**
     * A color with its switch: "" when the switch is off, null when the color is invalid.
     *
     * @param array<string, mixed> $input
     */
    protected function color(array $input, string $key): ?string
    {
        return $this->bool($input, $key . '_enabled')
            ? Settings::normalizeColor($this->string($input, $key))
            : '';
    }

    protected function getBaseUrl(Request $request): string
    {
        return $request->getBasePath() . '/plugins/pimpmyglpi/config';
    }
}
