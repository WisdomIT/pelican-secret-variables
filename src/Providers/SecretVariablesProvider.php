<?php

namespace WisdomIT\SecretVariables\Providers;

use App\Services\Servers\EnvironmentService;
use Illuminate\Support\ServiceProvider;
use WisdomIT\SecretVariables\Models\SecretVariable;

/**
 * Secret Variables — keep credentials out of the startup form and out of the database
 * in plain text.
 *
 * The problem it solves: `server_variables.variable_value` is a plain column, and the
 * startup page renders it in an ordinary text input. A Steam password typed there is
 * readable by anyone who can open the page or the database.
 *
 * Encryption alone is not enough, because wings needs the real value to build the
 * container environment. So the value is stored encrypted and put back **at the last
 * possible moment** — when the panel assembles the configuration it sends to wings.
 *
 * 🔴 That last step depends on one thing being true, and it was verified against a
 *    running panel before this plugin was written:
 *
 *      EnvironmentService::handle() processes `$this->additional` **after** it maps the
 *      server variables, and writes with `$variables->put()` — so an additional key with
 *      the same name overrides the stored value.
 *
 *    ⚠ But `EnvironmentService` has **no container binding**, so every injection gets a
 *      fresh instance and anything registered at boot is lost. It has to be shared first.
 *      Measured: without the singleton the override silently does nothing; with it the
 *      value reaches `ServerConfigurationStructureService::handle()['environment']`.
 */
class SecretVariablesProvider extends ServiceProvider
{
    public function register(): void
    {
        // ⚠ Must be `register()`, not `boot()` — anything already resolved keeps its own
        //   instance, and the config builder is resolved per request.
        $this->app->singleton(EnvironmentService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 2) . '/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2) . '/lang', 'secret-variables');

        $this->app->booted(fn () => $this->registerOverrides());
    }

    /**
     * Hand the decrypted value back to the environment builder, per secret variable.
     *
     * ⚠ The closure runs **per server** at config-build time, so it must stay cheap and
     *   must not assume a request context — wings config is also rebuilt from queue jobs.
     */
    private function registerOverrides(): void
    {
        $environment = $this->app->make(EnvironmentService::class);

        foreach (SecretVariable::managedEnvNames() as $envName) {
            $environment->setEnvironmentKey(
                $envName,
                fn ($server) => SecretVariable::valueFor($server, $envName) ?? '',
            );
        }
    }
}
