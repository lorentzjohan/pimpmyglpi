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
use GlpiPlugin\Pimpmyglpi\GlpiCompat;
use GlpiPlugin\Pimpmyglpi\ImageSlots;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;
use Plugin;
use Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

use function Safe\ini_get;
use function Safe\json_encode;

/**
 * Main configuration page: /plugins/pimpmyglpi/config
 *
 * What is the same for everyone: the login page and the other access screens, the forced
 * palette, the features of the plugin, and the tools (example images, restore GLPI).
 */
final class ConfigController extends AbstractConfigController
{
    /** Example files shipped in public/examples, applied by the "Apply the example images" button. */
    private const GLOBAL_EXAMPLES = [
        ImageSlots::LOGO_LOGIN       => 'logo-PimpMyGLPI-250-black.png',
        ImageSlots::LOGO_LOGIN_DARK  => 'logo-PimpMyGLPI-250-white.png',
        ImageSlots::LOGIN_BACKGROUND => 'login-background.jpg',
    ];

    private const PROFILE_EXAMPLES = [
        ImageSlots::FAVICON                 => 'favicon.ico',
        ImageSlots::LOGO_MENU               => 'logo-PimpMyGLPI-250-white.png',
        ImageSlots::LOGO_MENU_LIGHT         => 'logo-PimpMyGLPI-250-black.png',
        ImageSlots::LOGO_MENU_REDUCED       => 'logo-P-100-white.png',
        ImageSlots::LOGO_MENU_REDUCED_LIGHT => 'logo-P-100-black.png',
    ];

    #[Route('/config', name: 'config', methods: ['GET'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function show(Request $request): Response
    {
        $this->checkAccess();

        $settings = Settings::load();
        $images   = $settings->getImages();
        $palettes = $this->getPalettes();
        $scope    = ImageSlots::SCOPE_GLOBAL;

        $login_tone = ThemeCompiler::getLoginLogoTone($settings, $images);
        $source     = isset($images[ImageSlots::LOGIN_BACKGROUND]) ? __('background image', 'pimpmyglpi') : __('background color', 'pimpmyglpi');
        $is_panel   = str_starts_with($settings->get(Settings::LOGIN_POSITION), 'panel-');
        $login_info = $is_panel ? match ($login_tone) {
            'dark'  => __('The logo is on the side panel, whose color is dark: the logo for a dark background is used.', 'pimpmyglpi'),
            'light' => __('The logo is on the side panel, whose color is light: the logo for a light background is used.', 'pimpmyglpi'),
            default => __('The logo is on the side panel, which has the color of the palette: light palettes use the logo for a light background, dark palettes the logo for a dark background.', 'pimpmyglpi'),
        } : match ($login_tone) {
            'dark'  => sprintf(__('The login page background is dark (%s): the logo for a dark background is used.', 'pimpmyglpi'), $source),
            'light' => sprintf(__('The login page background is light (%s): the logo for a light background is used.', 'pimpmyglpi'), $source),
            default => __('The login page keeps the GLPI background: light palettes use the logo for a light background, dark palettes the logo for a dark background.', 'pimpmyglpi'),
        };

        $examples_url = $request->getBasePath() . '/plugins/pimpmyglpi/examples/';

        return $this->render('@pimpmyglpi/config_general.html.twig', [
            'active_tab'      => 'general',
            'base_url'        => $this->getBaseUrl($request),
            'form_url'        => $this->getBaseUrl($request),
            'settings'        => $settings->toArray(),
            'choices'         => $this->getChoiceLabels(),
            'positions'       => $this->getPositionLabels(),
            'palette_options' => $this->getPaletteOptions($palettes),
            'image_groups'    => $this->describeGroups($scope, $this->getImageGroups(), $images),
            'login_info'      => $login_info,
            'plugin_version'  => PLUGIN_PIMPMYGLPI_VERSION,
            'palette_scope'   => $scope,
            'palette_logos'   => ImageSlots::getPaletteLogos($scope),
            'palette_images'  => $this->describePaletteImages($scope, $palettes, $images),
            'logo_labels'     => [ImageSlots::LOGO_LOGIN => __('Login page logo', 'pimpmyglpi')],
            'logo_accept'     => ImageSlots::getAcceptAttribute(ImageSlots::LOGO_LOGIN),
            'logo_formats'    => strtoupper(implode(', ', ImageSlots::getDefinition(ImageSlots::LOGO_LOGIN)['types'])),
            'logo_max_size'   => ImageSlots::getDefinition(ImageSlots::LOGO_LOGIN)['max_size'],
            'examples_url'    => $examples_url,
            'examples'        => [
                'logo-PimpMyGLPI-250-white.png', 'logo-PimpMyGLPI-250-black.png', 'logo-PimpMyGLPI-250-grey.png',
                'logo-PimpMyGLPI-100-white.png', 'logo-PimpMyGLPI-100-black.png', 'logo-PimpMyGLPI-100-grey.png',
                'logo-P-100-white.png', 'logo-P-100-black.png', 'logo-P-100-grey.png',
                'favicon.ico', 'favicon.svg', 'apple-touch-icon.png', 'login-background.jpg',
            ],
            'base_path'       => $request->getBasePath(),
            'upload_limit'    => ini_get('upload_max_filesize'),
            'csrf_token'      => GlpiCompat::getCsrfToken(),
        ]);
    }

    #[Route('/config', name: 'config_update', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function update(Request $request): Response
    {
        $this->checkAccess();

        /** @var array<string, mixed> $input */
        $input    = $request->request->all();
        $settings = Settings::load();
        $palettes = $this->getPalettes();
        $errors   = [];

        $values = [
            Settings::NOTIFICATION_APP_NAME => $this->bool($input, Settings::NOTIFICATION_APP_NAME) ? '1' : '0',
            Settings::COLUMN_RESIZE         => $this->bool($input, Settings::COLUMN_RESIZE) ? '1' : '0',
            Settings::LOGIN_TITLE           => Settings::normalizeText($this->string($input, Settings::LOGIN_TITLE)),
            Settings::LOGIN_MESSAGE         => Settings::normalizeText($this->string($input, Settings::LOGIN_MESSAGE)),
            Settings::LOGIN_FOOTER_TEXT     => Settings::normalizeText($this->string($input, Settings::LOGIN_FOOTER_TEXT)),
        ];

        $palette = $this->string($input, Settings::FORCED_PALETTE);
        if ($palette !== '' && !isset($palettes[$palette])) {
            $errors[] = __('Unknown palette.', 'pimpmyglpi');
        }

        $values[Settings::FORCED_PALETTE] = $palette;

        foreach (array_keys(Settings::CHOICES) as $setting) {
            $value = $this->string($input, $setting) ?: Settings::DEFAULTS[$setting];
            if (!Settings::isValidChoice($setting, $value)) {
                $errors[] = __('Invalid value.', 'pimpmyglpi');
                $value = Settings::DEFAULTS[$setting];
            }

            $values[$setting] = $value;
        }

        foreach (array_keys(Settings::RANGES) as $setting) {
            $value = Settings::normalizeInt($setting, $this->string($input, $setting));
            if ($value === null) {
                [$min, $max] = Settings::RANGES[$setting];
                $errors[] = sprintf(__('Invalid number: between %1$d and %2$d.', 'pimpmyglpi'), $min, $max);
                $value = Settings::DEFAULTS[$setting];
            }

            $values[$setting] = $value;
        }

        foreach (Settings::COLORS as $setting) {
            $color = $this->color($input, $setting);
            if ($color === null) {
                $errors[] = __('Invalid color: use the #RRGGBB format.', 'pimpmyglpi');
                $color = '';
            }

            $values[$setting] = $color;
        }

        // ---- Images: everything is validated before anything is written ----------------
        $scope   = ImageSlots::SCOPE_GLOBAL;
        $images  = $settings->getImages();
        $uploads = $this->collectUploads(
            $request,
            $scope,
            $images,
            $this->getSlotLabels($this->getImageGroups()) + [ImageSlots::LOGO_LOGIN => __('Login page logo', 'pimpmyglpi')],
            $palettes,
            $errors,
        );

        if ($errors !== []) {
            $this->reportErrors($errors);

            return new RedirectResponse($this->getBaseUrl($request));
        }

        try {
            $images = $this->applyUploads($scope, $images, $uploads);
            $values[Settings::IMAGES] = json_encode($images, JSON_UNESCAPED_SLASHES);
            Settings::save($values);
            $this->compile();
            Session::addMessageAfterRedirect(__s('Settings saved', 'pimpmyglpi'));
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($this->getBaseUrl($request));
    }

    #[Route('/config/examples', name: 'config_examples', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function applyExamples(Request $request): Response
    {
        $this->checkAccess();

        try {
            $directory = Plugin::getPhpDir('pimpmyglpi') . '/public/examples/';

            $images = Settings::load()->getImages();
            foreach (self::GLOBAL_EXAMPLES as $slot => $file) {
                $info          = ImageStore::validateFile($slot, $directory . $file);
                $images[$slot] = ImageStore::store(ImageSlots::SCOPE_GLOBAL, $slot, $directory . $file, $info);
            }

            Settings::save([Settings::IMAGES => json_encode($images, JSON_UNESCAPED_SLASHES)]);

            $profile = ProfileRepository::getDefault();
            $images  = $profile->getImages();
            foreach (self::PROFILE_EXAMPLES as $slot => $file) {
                $info          = ImageStore::validateFile($slot, $directory . $file);
                $images[$slot] = ImageStore::store($profile->getScope(), $slot, $directory . $file, $info);
            }

            ProfileRepository::save($profile->with([Profile::IMAGES => json_encode($images, JSON_UNESCAPED_SLASHES)]));

            $this->compile();
            Session::addMessageAfterRedirect(__s('The example images are applied.', 'pimpmyglpi'));
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($this->getBaseUrl($request));
    }

    #[Route('/config/reset', name: 'config_reset', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function reset(Request $request): Response
    {
        $this->checkAccess();

        try {
            ImageStore::deleteAll();
            Settings::save(Settings::DEFAULTS);

            $default = ProfileRepository::getDefault();
            foreach (ProfileRepository::all() as $profile) {
                if (!$profile->is_default) {
                    ProfileRepository::delete($profile->id);
                }
            }

            foreach (array_keys(ProfileRepository::getAssignments()) as $entities_id) {
                ProfileRepository::assign($entities_id, null);
            }

            ProfileRepository::save(Profile::fromArray($default->id, $default->name, true, []));

            $this->compile();
            Session::addMessageAfterRedirect(__s('GLPI appearance restored.', 'pimpmyglpi'));
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse($this->getBaseUrl($request));
    }

    /**
     * Images of the login page, grouped by place.
     *
     * @return array<string, array{label: string, help: string, variants: list<array{slot: string, label: string, note: string, background: string}>}>
     */
    private function getImageGroups(): array
    {
        return [
            'login' => [
                'label'    => __('Login page logo', 'pimpmyglpi'),
                'help'     => __('GLPI format: 250 × 138 px, or 750 × 414 px and more for sharp screens.', 'pimpmyglpi'),
                'variants' => [
                    [
                        'slot'       => ImageSlots::LOGO_LOGIN,
                        'label'      => __('Light background', 'pimpmyglpi'),
                        'note'       => __('Dark logo.', 'pimpmyglpi'),
                        'background' => 'light',
                    ],
                    [
                        'slot'       => ImageSlots::LOGO_LOGIN_DARK,
                        'label'      => __('Dark background', 'pimpmyglpi'),
                        'note'       => __('Light logo.', 'pimpmyglpi'),
                        'background' => 'dark',
                    ],
                ],
            ],
            'background' => [
                'label'    => __('Login page background', 'pimpmyglpi'),
                'help'     => __('Covers the whole page. 1920 × 1080 px recommended. Its brightness picks the login page logo.', 'pimpmyglpi'),
                'variants' => [['slot' => ImageSlots::LOGIN_BACKGROUND, 'label' => '', 'note' => '', 'background' => 'checker']],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function getPositionLabels(): array
    {
        return [
            'top-left'      => __('Top left', 'pimpmyglpi'),
            'top-center'    => __('Top', 'pimpmyglpi'),
            'top-right'     => __('Top right', 'pimpmyglpi'),
            'middle-left'   => __('Left', 'pimpmyglpi'),
            'center'        => __('Center', 'pimpmyglpi'),
            'middle-right'  => __('Right', 'pimpmyglpi'),
            'bottom-left'   => __('Bottom left', 'pimpmyglpi'),
            'bottom-center' => __('Bottom', 'pimpmyglpi'),
            'bottom-right'  => __('Bottom right', 'pimpmyglpi'),
            'panel-left'    => __('Side panel on the left', 'pimpmyglpi'),
            'panel-right'   => __('Side panel on the right', 'pimpmyglpi'),
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function getChoiceLabels(): array
    {
        return [
            Settings::LOGIN_BG_FIT => [
                'cover'   => __('Cover the screen (cropped)', 'pimpmyglpi'),
                'contain' => __('Whole image (bands around)', 'pimpmyglpi'),
                'center'  => __('Original size, centered', 'pimpmyglpi'),
                'repeat'  => __('Tiled', 'pimpmyglpi'),
                'stretch' => __('Stretched', 'pimpmyglpi'),
            ],
            Settings::LOGIN_BOX_WIDTH => [
                'default' => __('GLPI default', 'pimpmyglpi'),
                'small'   => __('Small', 'pimpmyglpi'),
                'medium'  => __('Medium', 'pimpmyglpi'),
                'large'   => __('Large', 'pimpmyglpi'),
            ],
            Settings::LOGIN_FOOTER_MODE => [
                'default' => __('GLPI default', 'pimpmyglpi'),
                'custom'  => __('Custom text', 'pimpmyglpi'),
            ],
        ];
    }
}
