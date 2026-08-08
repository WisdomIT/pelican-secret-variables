<?php

/*
 |  Read by PluginService at boot as `config('secret-variables')` — the filename and the
 |  key are both derived from the plugin id.
 |
 |  ⚠ Defaults and choices only. Which variables are actually secret is per installation
 |     and lives in the database, not here.
 */

return [
    // Offered as a starting point when an admin first opens the settings: env names that
    // are credentials on the eggs Pelican ships. Nothing is applied automatically —
    // marking a variable secret moves its value, and that is not a silent operation.
    'suggested' => [
        'STEAM_USER',
        'STEAM_PASS',
        'STEAM_AUTH',
        'SRCDS_BETAPASS',
        'FIVEM_LICENSE',
        'KLEI_TOKEN',
    ],
];
