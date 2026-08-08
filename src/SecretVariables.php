<?php

namespace WisdomIT\SecretVariables;

use App\Models\Server;
use App\Models\User;
use WisdomIT\SecretVariables\Models\SecretVariable;

/**
 * The public interface other plugins call. **This is the supported surface** — the model,
 * the table and the provider are internal and may change.
 *
 * Written for callers like an AI assistant that collects a credential from a user and
 * must not leave it in `server_variables`.
 *
 * Callers must not depend on this plugin being installed:
 *
 * ```php
 * $api = 'WisdomIT\SecretVariables\SecretVariables';
 *
 * if (class_exists($api) && $api::isManaged('STEAM_PASS')) {
 *     $api::put($server, 'STEAM_PASS', $value, $actor);
 * } else {
 *     // fall back to the ordinary variable, or refuse to take the value at all
 * }
 * ```
 *
 * ⚠ There is deliberately **no getter**. Reading a secret back is what this plugin
 *   exists to prevent; the only consumer of the plaintext is the environment builder,
 *   inside this plugin. A caller that needs to know whether a value is set uses
 *   {@see has()}.
 */
final class SecretVariables
{
    /** Shown in place of a value wherever one would otherwise be displayed. */
    public const PLACEHOLDER = '••••••••';

    /**
     * Is this env name held by this plugin rather than by `server_variables`?
     *
     * Call before writing: if it is not managed, storing here would hide the value from
     * the panel without anything putting it back, and the server would start with an
     * empty variable.
     */
    public static function isManaged(string $envVariable): bool
    {
        return in_array($envVariable, SecretVariable::managedEnvNames(), true);
    }

    /** Does this server have a value stored for that variable? */
    public static function has(Server $server, string $envVariable): bool
    {
        return SecretVariable::query()
            ->where('server_id', $server->id)
            ->where('env_variable', $envVariable)
            ->exists();
    }

    /**
     * Store (or replace) a secret for one server.
     *
     * ⚠ The caller is responsible for not having already written the value somewhere
     *   else — a chat transcript, a log, `server_variables`. This plugin cannot unsee it.
     *
     * @param  ?User  $actor  who set it, for the audit trail
     */
    public static function put(Server $server, string $envVariable, string $value, ?User $actor = null): void
    {
        SecretVariable::query()->updateOrCreate(
            ['server_id' => $server->id, 'env_variable' => $envVariable],
            ['value' => $value, 'set_by' => $actor?->id],
        );

        SecretVariable::forgetManaged();
    }

    /** Remove a stored secret. The variable then resolves to an empty value. */
    public static function forget(Server $server, string $envVariable): void
    {
        SecretVariable::query()
            ->where('server_id', $server->id)
            ->where('env_variable', $envVariable)
            ->delete();

        SecretVariable::forgetManaged();
    }

    /**
     * Env names this plugin manages, for a caller that wants to mask its own output.
     *
     * @return array<int, string>
     */
    public static function managed(): array
    {
        return SecretVariable::managedEnvNames();
    }
}
