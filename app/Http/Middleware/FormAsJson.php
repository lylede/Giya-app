<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photo and quest forms sent by giya-upload.js (slow church signal: shrunk,
 * with progress, kept on the phone and sent later when it fails). The
 * controllers answer an ordinary form with a redirect; the script gets
 * JSON instead: where to go and the message, or why it was refused (422).
 * A send from the phone's waiting list (X-Giya-Later) keeps no message for
 * whatever page the pilgrim opens next: the script shows its own.
 */
class FormAsJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->expectsJson() || ! $response instanceof RedirectResponse || ! $request->hasSession()) {
            return $response;
        }

        $session = $request->session();
        $errors = $session->get('errors');
        if ($errors && $errors->any()) {
            $session->forget(['errors', '_old_input']);

            return response()->json(['message' => $errors->first()], 422);
        }

        $message = $session->get('success');
        if ($request->hasHeader('X-Giya-Later')) {
            $session->forget(['success', 'event_done']);
        }

        return response()->json(['redirect' => $response->getTargetUrl(), 'message' => $message]);
    }
}
