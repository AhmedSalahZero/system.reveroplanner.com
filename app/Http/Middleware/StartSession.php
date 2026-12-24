<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\StartSession as BaseStartSession;

/**
 * The live numbers ("….preview") are asked for while the person types, so one of them can arrive between a refused
 * save and the page that shows the reason. A normal request uses the messages up and writes its own old copy of the
 * session back. These requests change nothing in the session: they only keep it alive, as it is stored at that moment.
 */
class StartSession extends BaseStartSession
{
    protected function saveSession($request)
    {
        if (! $request->routeIs('*.preview')) {
            parent::saveSession($request);

            return;
        }

        $session = $request->session();
        $stored = $session->getHandler()->read($session->getId());
        if (is_string($stored) && $stored !== '') {
            $session->getHandler()->write($session->getId(), $stored);
        }
    }
}
