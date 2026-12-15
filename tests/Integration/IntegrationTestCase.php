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
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Pimpmyglpi\ImageSlots;
use GlpiPlugin\Pimpmyglpi\ImageStore;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Runtime;
use GlpiPlugin\Pimpmyglpi\Settings;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;

use function Safe\json_encode;

/**
 * Base class of the integration tests: they run inside GLPI, on its test database (each test
 * is rolled back) and its test files directory, with the plugin installed and activated.
 */
abstract class IntegrationTestCase extends DbTestCase
{
    protected const EXAMPLES = __DIR__ . '/../../public/examples/';

    public function tearDown(): void
    {
        // Files are not rolled back with the database.
        ImageStore::deleteAll();
        ThemeCompiler::clear();
        Runtime::reset();

        parent::tearDown();
    }

    /**
     * Validates and stores example images, as the configuration pages do: login page images
     * in the global settings, the other ones in the given profile ("Default" by default).
     *
     * @param array<string, string> $files Slot => example file name
     *
     * @return array<string, array{ext: string, mime: string, hash: string, width: int, height: int, tone: string}>
     */
    protected function storeExampleImages(array $files, ?Profile $profile = null): array
    {
        $profile ??= ProfileRepository::getDefault();
        $global    = Settings::load()->getImages();
        $own       = $profile->getImages();
        $stored    = [];
        foreach ($files as $slot => $file) {
            $path  = self::EXAMPLES . $file;
            $info  = ImageStore::validateFile($slot, $path);
            if (ImageSlots::isGlobalSlot($slot)) {
                $global[$slot] = $stored[$slot] = ImageStore::store(ImageSlots::SCOPE_GLOBAL, $slot, $path, $info);
            } else {
                $own[$slot] = $stored[$slot] = ImageStore::store($profile->getScope(), $slot, $path, $info);
            }
        }

        Settings::save([Settings::IMAGES => json_encode($global)]);
        ProfileRepository::save($profile->with([Profile::IMAGES => json_encode($own)]));

        return $stored;
    }

    /**
     * @param array<string, string> $values
     */
    protected function updateDefaultProfile(array $values): Profile
    {
        $profile = ProfileRepository::getDefault()->with($values);
        ProfileRepository::save($profile);

        return $profile;
    }

    /**
     * Creates an entity as GLPI does from its pages: GLPI adds the new entity to the active
     * entities of the session, which the test session must have.
     */
    protected function createEntity(string $name, int $parent = 0): int
    {
        $_SESSION['glpiactive_entity']         ??= 0;
        $_SESSION['glpiactiveentities']        ??= [0 => 0];
        $_SESSION['glpiactiveentities_string'] ??= "'0'";

        $entity = new Entity();
        $id     = $entity->add(['name' => $name . ' ' . bin2hex(random_bytes(4)), 'entities_id' => $parent]);
        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    protected static function permissions(string $path): int
    {
        clearstatcache(true, $path);

        return fileperms($path) & 0o777;
    }
}
