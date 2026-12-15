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

use Glpi\Controller\AbstractController;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Pimpmyglpi\ColumnWidths;
use GlpiPlugin\Pimpmyglpi\Runtime;
use JsonException;
use Session;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Column widths of the GLPI lists, for the logged-in user only. Called by `public/js/ui.js`
 * once per list displayed, and when the user resizes a column.
 */
final class ColumnController extends AbstractController
{
    #[Route('/columns/{itemtype}', name: 'columns', requirements: ['itemtype' => '[A-Za-z0-9_\\\\]{1,255}'], methods: ['GET'])]
    #[SecurityStrategy(Firewall::STRATEGY_AUTHENTICATED)]
    public function get(string $itemtype): Response
    {
        if (!$this->isEnabled() || !ColumnWidths::isValidItemtype($itemtype)) {
            return new JsonResponse(['enabled' => false]);
        }

        $users_id = Session::getLoginUserID();
        $users_id = is_numeric($users_id) ? (int) $users_id : 0;

        $response = new JsonResponse([
            'enabled' => true,
            'mode'    => ColumnWidths::isResizeModeOn($users_id),
            'widths'  => (object) ColumnWidths::get($users_id, $itemtype),
            'labels'  => [
                'toggle_on'  => __('Column widths: adjustment on', 'pimpmyglpi'),
                'toggle_off' => __('Adjust the column widths', 'pimpmyglpi'),
                'reset'      => __('Reset the column widths of this list', 'pimpmyglpi'),
                'handle'     => __('Drag to resize, double-click to fit the content', 'pimpmyglpi'),
            ],
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    #[Route('/columns/{itemtype}', name: 'columns_save', requirements: ['itemtype' => '[A-Za-z0-9_\\\\]{1,255}'], methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_AUTHENTICATED)]
    public function save(Request $request, string $itemtype): Response
    {
        if (!$this->isEnabled() || !ColumnWidths::isValidItemtype($itemtype)) {
            return new JsonResponse(['saved' => false], Response::HTTP_BAD_REQUEST);
        }

        $users_id = Session::getLoginUserID();
        $users_id = is_numeric($users_id) ? (int) $users_id : 0;
        $data     = $this->decode($request);

        if (array_key_exists('mode', $data)) {
            ColumnWidths::setResizeMode($users_id, $data['mode'] === true);
        }

        if (is_array($data['widths'] ?? null)) {
            ColumnWidths::set($users_id, $itemtype, $data['widths']);
        }

        return new JsonResponse(['saved' => true]);
    }

    private function isEnabled(): bool
    {
        return (Runtime::get()['column_resize'] ?? false) === true;
    }

    /**
     * @return array<mixed>
     */
    private function decode(Request $request): array
    {
        $content = $request->getContent();
        if ($content === '' || strlen($content) > 65535) {
            return [];
        }

        try {
            $data = json_decode($content, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }
}
