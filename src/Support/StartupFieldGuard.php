<?php

namespace WisdomIT\SecretVariables\Support;

use App\Filament\Components\Forms\Fields\StartupVariable;
use App\Models\Server;
use Filament\Facades\Filament;
use WisdomIT\SecretVariables\Models\SecretVariable;
use WisdomIT\SecretVariables\SecretVariables;

/**
 * Turns the Startup page's field into a write-only one for managed variables.
 *
 * The panel has no hook for "modify this core form", but the field is a Filament
 * component, and Filament components carry `configureUsing()` — a callback applied to
 * every instance as it is built. Verified against a running panel: the callback reaches
 * all of the Startup page's variable fields.
 *
 * ⚠ The callback runs for **every** StartupVariable on every render, so it has to stay
 *   cheap. The managed list is cached; the per-server lookup is one indexed query and
 *   only happens for a variable that is actually managed.
 */
final class StartupFieldGuard
{
    public static function register(): void
    {
        StartupVariable::configureUsing(static function (StartupVariable $component): void {
            $component->afterStateHydrated(static function (StartupVariable $component, $state) {
                $env = $component->getVariableEnv();

                if (!SecretVariables::isManaged((string) $env)) {
                    return;
                }

                $server = Filament::getTenant();

                // 🔴 Never hand the stored value to the form. The point of this plugin is
                //    that the value cannot be read back out of the panel — filling the
                //    input, even with a masked-looking string, means it is in the HTML.
                $component->state(null);

                $component
                    ->placeholder(
                        $server instanceof Server && SecretVariables::has($server, (string) $env)
                            ? trans('secret-variables::strings.field_set')
                            : trans('secret-variables::strings.field_empty')
                    )
                    ->helperText(trans('secret-variables::strings.field_help'))
                    ->extraInputAttributes(['type' => 'password', 'autocomplete' => 'new-password']);
            });
        });
    }

    /**
     * Persist what the user typed, and keep it out of `server_variables`.
     *
     * ⚠ Returns true when it handled the value, so the caller knows not to fall through
     *   to the panel's own write.
     */
    public static function capture(Server $server, string $env, ?string $value): bool
    {
        if (!SecretVariables::isManaged($env)) {
            return false;
        }

        // An empty submit means "leave it alone" — the field is always blank on load, so
        // treating blank as "clear it" would wipe the secret every time the page is saved.
        if ($value === null || $value === '') {
            return true;
        }

        SecretVariables::put($server, $env, $value, auth()->user());
        SecretVariable::forgetManaged();

        return true;
    }
}
