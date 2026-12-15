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
use Entity;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Pimpmyglpi\EntityTab;
use GlpiPlugin\Pimpmyglpi\Profile;
use GlpiPlugin\Pimpmyglpi\ProfileRepository;
use GlpiPlugin\Pimpmyglpi\Runtime;
use GlpiPlugin\Pimpmyglpi\ThemeCompiler;
use Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Saves the visual identity profile chosen in the "UI customization" tab of an entity.
 * Same rights as this GLPI tab: "Setup > General" update right and access to the entity.
 */
final class EntityController extends AbstractConfigController
{
    #[Route('/entity/{id}', name: 'entity_update', requirements: ['id' => '\d{1,10}'], methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
    public function update(Request $request, int $id): Response
    {
        Session::checkRight(Config::$rightname, UPDATE);
        $entity = new Entity();
        if (!$entity->getFromDB($id) || !Session::haveAccessToEntity($id)) {
            throw new AccessDeniedHttpException();
        }

        $value   = $request->request->getString('profile', EntityTab::INHERIT);
        $profile = $value === EntityTab::INHERIT ? null : ProfileRepository::find((int) $value);
        if ($value !== EntityTab::INHERIT && !$profile instanceof Profile) {
            $this->reportErrors([__('Unknown profile.', 'pimpmyglpi')]);

            return new RedirectResponse(EntityTab::getTabUrl($entity));
        }

        try {
            ProfileRepository::assign($id, $profile?->id);
            ThemeCompiler::compile();
            Runtime::reset();
            Session::addMessageAfterRedirect(__s('Visual identity profile saved.', 'pimpmyglpi'));
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }

        return new RedirectResponse(EntityTab::getTabUrl($entity));
    }
}
