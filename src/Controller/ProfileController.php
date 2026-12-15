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

use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Pimpmyglpi\ColorPresets;
use GlpiPlugin\Pimpmyglpi\CssPresets;
use GlpiPlugin\Pimpmyglpi\GlpiCompat;
use GlpiPlugin\Pimpmyglpi\ImageSlots;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;
use Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

use function Safe\ini_get;
use function Safe\json_encode;

/**
 * Visual identity profiles: /plugins/pimpmyglpi/config/profiles
 *
 * A profile holds what users see once logged in. Each entity chooses its profile in its
 * "UI customization" tab, or inherits the profile of its parent entity.
 */
final class ProfileController extends AbstractConfigController
{
    #[Route('/config/profiles', name: 'profiles', methods: ['GET'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function list(Request $request): Response
    {
        $this->checkAccess();

        $profiles = ProfileRepository::all();
        $entities = ProfileRepository::getEntityNames();
        $default  = ProfileRepository::getDefault();
        $root     = ProfileRepository::getAssignment(0) ?? $default->id;

        $rows = [];
        foreach ($profiles as $profile) {
            $images  = $profile->getImages();
            $rows[] = [
                'id'         => $profile->id,
                'name'       => $profile->getDisplayName(),
                'is_default' => $profile->is_default,
                'is_root'    => $profile->id === $root,
                'entities'   => $entities[$profile->id] ?? [],
                'colors'     => array_values(array_filter([
                    $profile->get(Profile::PRIMARY_COLOR),
                    $profile->get(Profile::MENU_COLOR),
                    $profile->get(Profile::SECONDARY_COLOR),
                    $profile->get(Profile::LINK_COLOR),
                ])),
                'logo'       => $this->describeImage($profile->getScope(), ImageSlots::LOGO_MENU, $images)
                    ?? $this->describeImage($profile->getScope(), ImageSlots::LOGO_MENU_LIGHT, $images),
                'app_name'   => $profile->get(Profile::APP_NAME),
            ];
        }

        return $this->render('@pimpmyglpi/config_profiles.html.twig', [
            'active_tab'     => 'profiles',
            'base_url'       => $this->getBaseUrl($request),
            'profiles'       => $rows,
            'copy_options'   => $this->getCopyOptions($profiles),
            'default_id'     => $default->id,
            'plugin_version' => PLUGIN_PIMPMYGLPI_VERSION,
            'base_path'      => $request->getBasePath(),
            'csrf_token'     => GlpiCompat::getCsrfToken(),
        ]);
    }

    #[Route('/config/profiles', name: 'profile_add', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function add(Request $request): Response
    {
        $this->checkAccess();

        $input = $this->input($request);
        $name  = Profile::normalizeName($this->string($input, 'name'));
        if ($name === '') {
            $this->reportErrors([__('The profile name is required.', 'pimpmyglpi')]);

            return new RedirectResponse($this->getBaseUrl($request) . '/profiles');
        }

        $source = $this->string($input, 'copy_from');
        try {
            $from = $source === 'empty' ? null : ProfileRepository::find((int) $source) ?? ProfileRepository::getDefault();
            $id   = $from instanceof Profile ? $this->copy($from, $name) : ProfileRepository::create($name, []);
            $this->compile();
            Session::addMessageAfterRedirect(sprintf(__s('Profile "%s" created.', 'pimpmyglpi'), htmlescape($name)));

            return new RedirectResponse($this->getBaseUrl($request) . '/profiles/' . $id);
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($this->getBaseUrl($request) . '/profiles');
    }

    #[Route('/config/profiles/{id}/duplicate', name: 'profile_duplicate', requirements: ['id' => '\d{1,10}'], methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function duplicate(Request $request, int $id): Response
    {
        $this->checkAccess();
        $profile = $this->getProfile($id);

        try {
            $copy_id = $this->copy($profile, sprintf(__('%s (copy)', 'pimpmyglpi'), $profile->getDisplayName()));
            $this->compile();
            Session::addMessageAfterRedirect(__s('Profile duplicated.', 'pimpmyglpi'));

            return new RedirectResponse($this->getBaseUrl($request) . '/profiles/' . $copy_id);
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($this->getBaseUrl($request) . '/profiles');
    }

    #[Route('/config/profiles/{id}/delete', name: 'profile_delete', requirements: ['id' => '\d{1,10}'], methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function delete(Request $request, int $id): Response
    {
        $this->checkAccess();
        $profile = $this->getProfile($id);

        if ($profile->is_default) {
            $this->reportErrors([__('The "Default" profile cannot be deleted.', 'pimpmyglpi')]);

            return new RedirectResponse($this->getBaseUrl($request) . '/profiles');
        }

        try {
            ProfileRepository::delete($profile->id);
            ImageStore::deleteScope($profile->getScope());
            $this->compile();
            Session::addMessageAfterRedirect(__s('Profile deleted: its entities use the profile of their parent entity again.', 'pimpmyglpi'));
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($this->getBaseUrl($request) . '/profiles');
    }

    #[Route('/config/profiles/{id}', name: 'profile', requirements: ['id' => '\d{1,10}'], methods: ['GET'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function show(Request $request, int $id): Response
    {
        $this->checkAccess();

        $profile  = $this->getProfile($id);
        $images   = $profile->getImages();
        $palettes = $this->getPalettes();
        $scope    = $profile->getScope();

        $messages   = [];
        $menu_color = $profile->get(Profile::MENU_COLOR);
        if ($menu_color !== '' && ThemeCompiler::isLight($menu_color)) {
            foreach ([ImageSlots::LOGO_MENU => ImageSlots::LOGO_MENU_LIGHT, ImageSlots::LOGO_MENU_REDUCED => ImageSlots::LOGO_MENU_REDUCED_LIGHT] as $dark => $light) {
                if (isset($images[$dark]) && !isset($images[$light])) {
                    $messages['menu'] = __('The main menu color is light: add the logos for light menus, the logos for dark menus may not be readable.', 'pimpmyglpi');
                }
            }
        }

        $entities = ProfileRepository::getEntityNames()[$profile->id] ?? [];

        return $this->render('@pimpmyglpi/config_profile.html.twig', [
            'active_tab'      => 'profiles',
            'base_url'        => $this->getBaseUrl($request),
            'form_url'        => $this->getBaseUrl($request) . '/profiles/' . $profile->id,
            'profile'         => ['id' => $profile->id, 'name' => $profile->getDisplayName(), 'is_default' => $profile->is_default],
            'entities'        => $entities,
            'settings'        => $profile->toArray(),
            'choices'         => $this->getChoiceLabels(),
            'palette_options' => $this->getPaletteOptions($palettes),
            'image_groups'    => $this->describeGroups($scope, $this->getImageGroups(), $images),
            'helpdesk_image'  => $this->describeGroups($scope, $this->getHelpdeskGroup(), $images)[0],
            'font_file'       => $this->describeSlot($scope, ImageSlots::FONT, $images),
            'messages'        => $messages,
            'palette_scope'   => $scope,
            'palette_logos'   => ImageSlots::getPaletteLogos($scope),
            'palette_images'  => $this->describePaletteImages($scope, $palettes, $images),
            'logo_labels'     => $this->getPaletteLogoLabels(),
            'logo_accept'     => ImageSlots::getAcceptAttribute(ImageSlots::LOGO_MENU),
            'logo_formats'    => strtoupper(implode(', ', ImageSlots::getDefinition(ImageSlots::LOGO_MENU)['types'])),
            'logo_max_size'   => ImageSlots::getDefinition(ImageSlots::LOGO_MENU)['max_size'],
            'color_presets'   => ColorPresets::getAll(),
            'css_presets'     => CssPresets::getAll(),
            'plugin_version'  => PLUGIN_PIMPMYGLPI_VERSION,
            'base_path'       => $request->getBasePath(),
            'upload_limit'    => ini_get('upload_max_filesize'),
            'csrf_token'      => GlpiCompat::getCsrfToken(),
        ]);
    }

    #[Route('/config/profiles/{id}', name: 'profile_update', requirements: ['id' => '\d{1,10}'], methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function update(Request $request, int $id): Response
    {
        $this->checkAccess();

        $profile  = $this->getProfile($id);
        $url      = $this->getBaseUrl($request) . '/profiles/' . $profile->id;
        $input    = $this->input($request);
        $palettes = $this->getPalettes();
        $errors   = [];

        $name = Profile::normalizeName($this->string($input, 'name'));
        if ($name === '') {
            $errors[] = __('The profile name is required.', 'pimpmyglpi');
        }

        if ($profile->is_default && $name === __('Default', 'pimpmyglpi')) {
            // Keeps the name that is shown in the language of each user.
            $name = Profile::DEFAULT_NAME;
        }

        $values = [
            Profile::APP_NAME                    => Settings::normalizeAppName($this->string($input, Profile::APP_NAME)),
            Profile::FOOTER_TEXT                 => Settings::normalizeText($this->string($input, Profile::FOOTER_TEXT)),
            Profile::HELPDESK_SEARCH_PLACEHOLDER => Settings::normalizeText($this->string($input, Profile::HELPDESK_SEARCH_PLACEHOLDER)),
            Profile::CUSTOM_CSS                  => ThemeCompiler::sanitizeCustomCss($this->string($input, Profile::CUSTOM_CSS)),
        ];

        foreach (Profile::SWITCHES as $setting) {
            $values[$setting] = $this->bool($input, $setting) ? '1' : '0';
        }

        foreach (array_keys(Profile::CHOICES) as $setting) {
            $value = $this->string($input, $setting) ?: Profile::DEFAULTS[$setting];
            if (!Profile::isValidChoice($setting, $value)) {
                $errors[] = __('Invalid value.', 'pimpmyglpi');
                $value = Profile::DEFAULTS[$setting];
            }

            $values[$setting] = $value;
        }

        foreach (Profile::COLORS as $setting) {
            $color = $this->color($input, $setting);
            if ($color === null) {
                $errors[] = __('Invalid color: use the #RRGGBB format.', 'pimpmyglpi');
                $color = '';
            }

            $values[$setting] = $color;
        }

        if (mb_strlen($this->string($input, Profile::CUSTOM_CSS)) > Settings::CUSTOM_CSS_MAX_LENGTH) {
            $errors[] = sprintf(__('The custom CSS is too long: %d characters at most.', 'pimpmyglpi'), Settings::CUSTOM_CSS_MAX_LENGTH);
        }

        // ---- Images: everything is validated before anything is written ----------------
        $scope   = $profile->getScope();
        $images  = $profile->getImages();
        $labels  = $this->getSlotLabels($this->getImageGroups() + $this->getHelpdeskGroup())
            + [ImageSlots::FONT => __('Font file', 'pimpmyglpi')];
        $uploads = $this->collectUploads($request, $scope, $images, $labels, $palettes, $errors);

        $has_font = (isset($images[ImageSlots::FONT]) && !in_array(ImageSlots::FONT, $uploads['delete'], true))
            || isset($uploads['validated'][ImageSlots::FONT]);
        if ($values[Profile::FONT] === 'custom' && !$has_font) {
            $errors[] = __('Add a font file to use your own font.', 'pimpmyglpi');
        }

        if ($errors !== []) {
            $this->reportErrors($errors);

            return new RedirectResponse($url);
        }

        try {
            $images                  = $this->applyUploads($scope, $images, $uploads);
            $values[Profile::IMAGES] = json_encode($images, JSON_UNESCAPED_SLASHES);
            ProfileRepository::save(Profile::fromArray($profile->id, $name, $profile->is_default, $values));
            $this->compile();
            Session::addMessageAfterRedirect(__s('Settings saved', 'pimpmyglpi'));
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($url);
    }

    private function getProfile(int $id): Profile
    {
        $profile = ProfileRepository::find($id);
        if (!$profile instanceof Profile) {
            throw new NotFoundHttpException();
        }

        return $profile;
    }

    /**
     * New profile with the settings and the files of another one.
     */
    private function copy(Profile $from, string $name): int
    {
        $id     = ProfileRepository::create($name, $from->toArray());
        $images = $from->getImages();
        ImageStore::copyScope($from->getScope(), ImageSlots::profileScope($id), $images);

        return $id;
    }

    /**
     * @param array<int, Profile> $profiles
     *
     * @return array<int|string, string> Profile ID (or "empty") => label
     */
    private function getCopyOptions(array $profiles): array
    {
        $options = [];
        foreach ($profiles as $profile) {
            $options[$profile->id] = sprintf(__('Copy of "%s"', 'pimpmyglpi'), $profile->getDisplayName());
        }

        $options['empty'] = __('Empty (GLPI appearance)', 'pimpmyglpi');

        return $options;
    }

    /**
     * Images of a profile, grouped by place. Logos have a variant for dark and for light
     * backgrounds: the one that matches the actual background is used.
     *
     * @return array<string, array{label: string, help: string, variants: list<array{slot: string, label: string, note: string, background: string}>}>
     */
    private function getImageGroups(): array
    {
        $dark_menu = [
            'label'      => __('Dark menu', 'pimpmyglpi'),
            'note'       => __('Light logo. GLPI menus are dark: used by default.', 'pimpmyglpi'),
            'background' => 'dark',
        ];
        $light_menu = [
            'label'      => __('Light menu', 'pimpmyglpi'),
            'note'       => __('Dark logo. Used when the main menu color is light.', 'pimpmyglpi'),
            'background' => 'light',
        ];

        return [
            'favicon' => [
                'label'    => __('Favicon', 'pimpmyglpi'),
                'help'     => __('Icon of the browser tab. Square, 32 × 32 px or more (a multi-size ICO is best).', 'pimpmyglpi'),
                'variants' => [['slot' => ImageSlots::FAVICON, 'label' => '', 'note' => '', 'background' => 'checker']],
            ],
            'menu' => [
                'label'    => __('Main menu logo', 'pimpmyglpi'),
                'help'     => __('GLPI format: 100 × 55 px, or 250 × 138 px and more for sharp screens.', 'pimpmyglpi'),
                'variants' => [
                    ['slot' => ImageSlots::LOGO_MENU] + $dark_menu,
                    ['slot' => ImageSlots::LOGO_MENU_LIGHT] + $light_menu,
                ],
            ],
            'menu_reduced' => [
                'label'    => __('Collapsed menu logo', 'pimpmyglpi'),
                'help'     => __('Square. GLPI format: 53 × 53 px, or 159 × 159 px and more for sharp screens.', 'pimpmyglpi'),
                'variants' => [
                    ['slot' => ImageSlots::LOGO_MENU_REDUCED] + $dark_menu,
                    ['slot' => ImageSlots::LOGO_MENU_REDUCED_LIGHT] + $light_menu,
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, help: string, variants: list<array{slot: string, label: string, note: string, background: string}>}>
     */
    private function getHelpdeskGroup(): array
    {
        return [
            'helpdesk' => [
                'label'    => __('Helpdesk home page background', 'pimpmyglpi'),
                'help'     => __('Behind the title and the search bar. 1920 × 500 px recommended.', 'pimpmyglpi'),
                'variants' => [['slot' => ImageSlots::HELPDESK_BACKGROUND, 'label' => '', 'note' => '', 'background' => 'checker']],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function getPaletteLogoLabels(): array
    {
        return [
            ImageSlots::LOGO_MENU         => __('Main menu logo', 'pimpmyglpi'),
            ImageSlots::LOGO_MENU_REDUCED => __('Collapsed menu logo', 'pimpmyglpi'),
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function getChoiceLabels(): array
    {
        return [
            Profile::RADIUS => [
                'default' => __('GLPI default', 'pimpmyglpi'),
                'square'  => __('Square', 'pimpmyglpi'),
                'rounded' => __('Rounded', 'pimpmyglpi'),
            ],
            Profile::FONT => [
                'default' => __('GLPI default (Inter)', 'pimpmyglpi'),
                'system'  => __('Operating system font', 'pimpmyglpi'),
                'sans'    => 'Arial / Helvetica',
                'serif'   => 'Georgia (serif)',
                'custom'  => __('Your own font (file below)', 'pimpmyglpi'),
            ],
            Profile::FOOTER_MODE => [
                'none'   => __('None (GLPI default)', 'pimpmyglpi'),
                'custom' => __('Custom text', 'pimpmyglpi'),
            ],
        ];
    }
}
