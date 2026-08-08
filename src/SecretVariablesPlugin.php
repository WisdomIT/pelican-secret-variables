<?php

namespace WisdomIT\SecretVariables;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Filament plugin contract. Pelican requires `class` in plugin.json to name a type that
 * implements this — without it the plugin errors with `Undefined array key "class"`.
 *
 * The real work is in {@see Providers\SecretVariablesProvider}, which Pelican discovers
 * automatically from `src/Providers/`.
 */
class SecretVariablesPlugin implements Plugin
{
    public function getId(): string
    {
        return 'secret-variables';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}
}
