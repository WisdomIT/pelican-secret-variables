<?php

namespace WisdomIT\SecretVariables\Support;

use App\Models\ServerVariable;
use WisdomIT\SecretVariables\SecretVariables;

/**
 * Catches a managed value on its way into `server_variables` and diverts it.
 *
 * Guarding only the Startup form would not be enough. The panel writes that table from
 * several places — the form, the application API, and any plugin that provisions a
 * server — and a credential that leaks through one of them is just as exposed. A model
 * event sits under all of them.
 *
 * ⚠ This is why the Startup form guard is presentation only. The *write* is stopped
 *   here, once, for every path.
 */
final class VariableInterceptor
{
    public static function register(): void
    {
        ServerVariable::saving(static function (ServerVariable $model): bool {
            $env = $model->variable?->env_variable;

            if (!is_string($env) || !SecretVariables::isManaged($env)) {
                return true;
            }

            $value = $model->variable_value;

            // Blank means the caller had nothing to say about it — the Startup field
            // always renders empty for a managed variable, so a plain save of that page
            // must not be read as "clear the secret".
            if ($value === null || $value === '') {
                $model->variable_value = '';

                return true;
            }

            // 🔴 Divert, then blank. The row still has to be written — the panel and the
            //    egg both expect a ServerVariable to exist — but it holds nothing.
            if ($model->server) {
                SecretVariables::put($model->server, $env, (string) $value, auth()->user());
            }

            $model->variable_value = '';

            return true;
        });
    }
}
