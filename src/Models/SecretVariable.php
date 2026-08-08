<?php

namespace WisdomIT\SecretVariables\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * A credential held outside `server_variables`.
 *
 * ⚠ `value` is cast to `encrypted`, so it is never readable in the database or in a
 *   backup of it. It is decrypted only by {@see valueFor()}, which the environment
 *   builder calls while assembling what goes to wings.
 */
class SecretVariable extends Model
{
    protected $table = 'secret_variables';

    protected $fillable = ['server_id', 'env_variable', 'value', 'set_by'];

    /** @var array<string, string> */
    protected $casts = [
        'value' => 'encrypted',
    ];

    /** Never let a secret ride along in a serialised model. */
    protected $hidden = ['value'];

    /**
     * Env names this plugin manages, across all servers.
     *
     * The environment builder needs the list once per boot to register its overrides, so
     * this is cached — a query per request for a list that changes when an admin edits
     * settings is not worth it.
     *
     * ⚠ Anything that adds or removes a managed variable must call {@see forgetManaged()}.
     *
     * @return array<int, string>
     */
    public static function managedEnvNames(): array
    {
        if (!Schema::hasTable('secret_variables')) {
            return [];
        }

        return Cache::remember(
            'secret-variables.managed',
            now()->addMinutes(10),
            fn () => static::query()->distinct()->pluck('env_variable')->all(),
        );
    }

    public static function forgetManaged(): void
    {
        Cache::forget('secret-variables.managed');
    }

    /**
     * The decrypted value for one server, or null when this server has none.
     *
     * ⚠ Returning null is meaningful: the override still applies and writes an empty
     *   string, which is what a variable with no value would have been anyway.
     */
    public static function valueFor(Server $server, string $envVariable): ?string
    {
        return static::query()
            ->where('server_id', $server->id)
            ->where('env_variable', $envVariable)
            ->value('value');
    }
}
