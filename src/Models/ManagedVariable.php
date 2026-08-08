<?php

namespace WisdomIT\SecretVariables\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * An env name this plugin has taken over, panel-wide.
 *
 * Separate from {@see SecretVariable} on purpose — this is the *declaration*, that is the
 * *value*. The declaration has to come first or nothing is ever intercepted.
 */
class ManagedVariable extends Model
{
    protected $table = 'secret_managed_variables';

    protected $fillable = ['env_variable'];

    private const CACHE_KEY = 'secret-variables.managed';

    /**
     * Read on every `ServerVariable` save and every Startup field render, so it is cached.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        // The provider boots before this plugin's own migration has ever run — the panel
        // boots the app in order to install and migrate.
        if (!Schema::hasTable('secret_managed_variables')) {
            return [];
        }

        return Cache::rememberForever(
            self::CACHE_KEY,
            fn () => static::query()->orderBy('env_variable')->pluck('env_variable')->all(),
        );
    }

    /**
     * Replace the managed set.
     *
     * ⚠ Un-managing a variable does **not** delete the secrets already stored for it, and
     *   does not put them back into `server_variables`. Restoring them would re-expose
     *   exactly what the admin asked to hide, so the values stay here, inert, and come
     *   back if the variable is managed again. Servers relying on that variable get an
     *   empty value until it is re-managed or set again by hand — that is the destructive
     *   part, and the settings form warns about it.
     *
     * @param array<int, string> $names
     */
    public static function sync(array $names): void
    {
        $names = array_values(array_unique(array_filter(array_map('trim', $names))));

        static::query()->whereNotIn('env_variable', $names ?: [''])->delete();

        foreach ($names as $name) {
            static::query()->firstOrCreate(['env_variable' => $name]);
        }

        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
