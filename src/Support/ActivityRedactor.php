<?php

namespace WisdomIT\SecretVariables\Support;

use App\Models\ActivityLog;
use WisdomIT\SecretVariables\SecretVariables;

/**
 * Keeps a managed value out of the activity log.
 *
 * The panel records every startup edit as `server:startup.edit` with the old and the new
 * value in its properties — from the Startup page and from the client API alike. That
 * happens in the caller, with the value the user typed, so diverting the write in
 * {@see VariableInterceptor} does not help: the row in `server_variables` is blank, and
 * the log entry next to it holds the plaintext.
 *
 * 🔴 Anyone with `activity.read` on the server can read that entry. Measured on
 *    1.0.0-rc.4: a subuser holding only `startup.read` + `activity.read` got the secret
 *    back from `GET /api/client/servers/{id}/activity`.
 *
 * ⚠ Hooked on the model, not on the event the panel dispatches afterwards
 *   (`ActivityLogged`) — by then the row is already written, and webhooks listening to
 *   that event would have been handed the plaintext too.
 *
 * ⚠ Not tied to the event name. Any entry that names a managed variable and carries
 *   `old` / `new` is redacted, so an edit path added upstream later is covered as long as
 *   it keeps the same shape.
 */
final class ActivityRedactor
{
    public static function register(): void
    {
        ActivityLog::saving(static function (ActivityLog $log): void {
            $properties = $log->properties;

            if (!$properties || !is_string($env = $properties->get('variable'))) {
                return;
            }

            if (!SecretVariables::isManaged($env)) {
                return;
            }

            foreach (['old', 'new'] as $key) {
                $value = $properties->get($key);

                // Blank stays blank — "was empty" / "left alone" is not a secret, and it
                // is the only part of the entry that is still worth reading.
                if ($value !== null && $value !== '') {
                    $properties->put($key, SecretVariables::PLACEHOLDER);
                }
            }

            $log->properties = $properties;
        });
    }
}
