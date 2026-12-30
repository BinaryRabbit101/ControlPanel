<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-style auth for the Shortcut endpoints. An iOS Shortcut has no
 * session cookie or CSRF token, so the account's API token (Profile → "API
 * token") is the whole auth story — sent as `X-Api-Token` or
 * `Authorization: Bearer` (the estate standard; no per-site aliases).
 * Whitespace is trimmed because a value pasted into a Shortcuts text field
 * can carry a trailing newline. The matching user becomes the request's user,
 * so every action is attributed to whoever minted the token.
 *
 * Gerald's service key (`control_panel.shortcut.gerald_token`, GERALD_SERVICE_TOKEN)
 * is the one other key, on the same header. It belongs to no account: the request
 * has no user and carries the attribute `api_service` = 'gerald', which lands in
 * action_logs.via. It opens only the session routes in GERALD_ROUTES; anywhere
 * else it is a 401. Empty = off.
 *
 * The 401 body carries `message` (like every success body) so a Shortcut's
 * "Get Dictionary Value → message" step shows a reason instead of nothing.
 */
class RequireApiToken
{
    /** The only routes Gerald's key opens. */
    public const GERALD_ROUTES = [
        'api.shortcut.projects',
        'api.shortcut.session',
        'api.shortcut.resume',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $given = trim((string) ($request->header('X-Api-Token') ?? $request->bearerToken() ?? ''));
        $user = User::findByApiToken($given);

        if ($user !== null) {
            $request->setUserResolver(fn () => $user);

            return $next($request);
        }

        if ($this->isGeraldKey($given)) {
            if (! in_array($request->route()?->getName(), self::GERALD_ROUTES, true)) {
                return $this->refuse("Gerald's key only opens Claude sessions.");
            }

            $request->attributes->set('api_service', 'gerald');
            $request->setUserResolver(fn () => null);

            return $next($request);
        }

        return $this->refuse($given === ''
            ? 'No API token was sent. Add an X-Api-Token header with the token from Profile.'
            : 'That API token is not valid. Copy the current one from Profile → API token.');
    }

    /** Constant time: both sides are hashed to the same length before comparing. */
    private function isGeraldKey(string $given): bool
    {
        $key = trim((string) config('control_panel.shortcut.gerald_token', ''));

        if ($key === '' || $given === '') {
            return false;
        }

        return hash_equals(hash('sha256', $key), hash('sha256', $given));
    }

    private function refuse(string $message): Response
    {
        return response()->json([
            'ok' => false,
            'error' => 'unauthorized',
            'message' => $message,
        ], 401);
    }
}
