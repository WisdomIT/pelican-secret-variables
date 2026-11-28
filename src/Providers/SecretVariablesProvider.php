<?php

namespace WisdomIT\SecretVariables\Providers;

use App\Services\Servers\EnvironmentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use WisdomIT\SecretVariables\Models\ManagedVariable;
use WisdomIT\SecretVariables\Models\SecretVariable;
use WisdomIT\SecretVariables\Support\ActivityRedactor;
use WisdomIT\SecretVariables\Support\StartupFieldGuard;
use WisdomIT\SecretVariables\Support\VariableInterceptor;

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

        $this->app->booted(function (): void {
            $this->registerOverrides();

            // 쓰기는 모델 계층에서 한 번만 막는다 — 폼·API·타 플러그인 전부 여기를 지난다.
            VariableInterceptor::register();

            // 보여 주는 쪽은 Startup 폼에서만 손본다.
            StartupFieldGuard::register();

            // The panel logs the typed value next to the edit; keep it out of the log.
            ActivityRedactor::register();
        });
    }

    /**
     * Hand the decrypted value back to the environment builder, per secret variable.
     *
     * ⚠ The closure runs **per server** at config-build time, so it must stay cheap and
     *   must not assume a request context — wings config is also rebuilt from queue jobs.
     *
     * 🔴 Registration happens once per process, for the names known at that moment. Two
     *    consequences to design around, not to discover later:
     *
     *      - Marking a *new* variable secret does not take effect in an already-booted
     *        process. Web requests are fine (fresh container each time), but **queue
     *        workers are long-lived** — they need restarting, exactly like a code deploy.
     *      - Until it does take effect, that variable resolves from `server_variables`,
     *        which the plugin blanks. An empty value, not the old one.
     *
     *    So moving a variable under management has to be treated as a deploy-shaped
     *    operation: write the row, forget the cache, restart workers.
     *
     *    Restarting workers automatically on save was considered and **deliberately not
     *    done**. Managing a variable is a rare, admin-initiated act, and having a settings
     *    form reach out and bounce the queue is a surprising amount of blast radius for
     *    it — a stuck or mid-flight job would be paid for by someone who did not ask.
     *    It is documented instead.
     */
    private function registerOverrides(): void
    {
        // 🔴 The provider boots before this plugin's own migration has ever run — the
        //    panel boots the app to install and migrate. Querying unguarded takes the
        //    whole panel down with "no such table" (measured on first deploy).
        if (!Schema::hasTable('secret_variables') || !Schema::hasTable('secret_managed_variables')) {
            return;
        }

        $environment = $this->app->make(EnvironmentService::class);

        foreach (ManagedVariable::names() as $envName) {
            $environment->setEnvironmentKey(
                $envName,
                fn ($server) => SecretVariable::valueFor($server, $envName) ?? '',
            );
        }
    }
}
