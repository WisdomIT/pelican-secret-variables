<?php

namespace WisdomIT\SecretVariables\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;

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
     * Env names this plugin manages.
     *
     * ⚠ Delegates to {@see ManagedVariable} — the declaration lives there, not here.
     *   Deriving it from stored secrets would never intercept a first write.
     *
     * @return array<int, string>
     */
    public static function managedEnvNames(): array
    {
        return ManagedVariable::names();
    }

    public static function forgetManaged(): void
    {
        ManagedVariable::forget();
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
