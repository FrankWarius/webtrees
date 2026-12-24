<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Http\RequestHandlers;

use Aura\Router\Route;
use Fig\Http\Message\StatusCodeInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Middleware\BadBotBlocker;
use Fisharebest\Webtrees\Registry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function response;

final class NotFound implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Robots don't need pretty error pages
        if ($request->getAttribute(BadBotBlocker::ROBOT_ATTRIBUTE_NAME) !== null) {
            return response('', StatusCodeInterface::STATUS_NOT_FOUND);
        }

        // *** Mod: Ohne Treffer im Router fehlt das Attribut "route", das Layout
        // und Menues fuer die Fehlerseite brauchen. Eine benannte leere Route
        // ergibt die Body-Klasse wt-route-NotFound.
        $request = $request->withAttribute('route', (new Route())->name(self::class));

        // Need the request to generate a route/error page.
        Registry::container()->set(ServerRequestInterface::class, $request);

        // *** Mod: 404 statt Umleitung auf die Startseite, wie in 2.3.
        // Den Standard-Baum fuer die Fehlerseite setzt HandleExceptions.
        throw new HttpNotFoundException();
    }
}
