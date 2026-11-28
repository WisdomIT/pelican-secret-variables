# Secret Variables

Keep credentials out of the startup form, and out of the database in plain text.

> **Status: early but in use.** The mechanism and both interfaces work end to end,
> verified against a running panel. Released at v0.1.0 — the surface may still move
> before 1.0.

---

## What is Pelican Panel?

[Pelican](https://pelican.dev) is a free, open-source **game server control panel** —
a web interface for creating and managing game servers, each in its own Docker container.
**Plugins** extend it without modifying core files, and the
**[Pelican Hub](https://hub.pelican.dev/plugins)** is where you find them.

---

## The problem

Some games cannot be installed anonymously. Project Zomboid, for example, needs a Steam
account that owns the game, so the server's egg asks for `STEAM_USER` and `STEAM_PASS`.

Those go into `server_variables.variable_value` — an ordinary column — and the **Startup**
page renders them in an ordinary text input. The consequence:

- Anyone who can open the server's Startup page reads the password
- Anyone with database access, or a copy of a backup, reads it too
- It stays there forever, long after the install that needed it

That is a third-party credential belonging to the person who set the server up, sitting in
the clear in someone else's infrastructure.

## What this plugin does

An admin picks which variables are secret, on the plugin's **Settings** screen. For those:

- The value is stored **encrypted** in this plugin's own table, using the panel's
  `APP_KEY` — not in `server_variables`
- The Startup page shows a write-only field: you can replace the value, you cannot read it
  back
- The real value is handed to wings **only when the container configuration is built**
- Activity log entries for an edit show `••••••••` instead of the typed value — the panel
  logs old and new values for every startup edit, readable by anyone with `activity.read`

### The write is stopped once, not per form

Guarding the Startup form would not be enough — `server_variables` is also written by the
application API and by other plugins that provision servers. The diversion happens on the
`ServerVariable` model itself, so every path goes through it. The form guard is
presentation only.

### Un-managing a variable is destructive

Stored values are **not** put back into `server_variables` — restoring them would
re-expose exactly what was being hidden. They stay here, inert, and come back if the
variable is managed again. Until then the servers using it get an empty value.

## Why it cannot simply encrypt the existing column

wings needs the plaintext to start the container. Encryption at rest is only half the
answer — something has to put the value back on the way out.

Pelican has exactly the right seam for that. `EnvironmentService::handle()` builds the
environment from the server's variables, then applies dynamically registered keys **after**
them, writing with `put()`:

```php
foreach ($this->additional as $key => $closure) {
    $variables->put($key, call_user_func($closure, $server));
}
```

So a registered key with the same name wins. The plugin registers one per managed
variable, and each closure decrypts on demand.

**One catch, measured rather than assumed:** `EnvironmentService` has no container
binding, so every injection gets a fresh instance and anything registered at boot is
thrown away. The plugin binds it as a singleton in `register()` first. Verified end to
end against a running panel — the overridden value arrives in
`ServerConfigurationStructureService::handle()['environment']`.

## Using it from another plugin

`WisdomIT\SecretVariables\SecretVariables` is the supported surface. The model, the
table and the provider are internal.

```php
$api = 'WisdomIT\SecretVariables\SecretVariables';

if (class_exists($api) && $api::isManaged('STEAM_PASS')) {
    $api::put($server, 'STEAM_PASS', $value, $actor);
} else {
    // not installed, or that variable is not managed here — do not store the value
}
```

| | |
|---|---|
| `isManaged(string $env): bool` | Is this variable held here? Check before writing |
| `has(Server, string $env): bool` | Does this server have a value set? |
| `put(Server, string $env, string $value, ?User $actor)` | Store or replace |
| `forget(Server, string $env)` | Remove |
| `managed(): array` | Every managed env name, for callers masking their own output |
| `SecretVariables::PLACEHOLDER` | What to display in place of a value |

⚠ **There is no getter, on purpose.** Reading a secret back is the thing this plugin
exists to prevent. The only consumer of the plaintext is the environment builder, inside
this plugin.

⚠ Guard the call with `class_exists`. A plugin that hard-depends on this one breaks on
every panel that does not have it — and storing a credential in `server_variables` as a
fallback would defeat the point, so the honest fallback is usually to refuse the value.

## What it does *not* do

**It does not clean up what was logged before.** Entries written before v0.1.2, or
before a variable was marked as managed, keep whatever value they recorded. Check the
server's activity log and rotate the credential if it was ever typed in while exposed.

**It does not stop a value from being needed at boot.** A common instinct is to use the
credential during install and then delete it. For Steam games that breaks quietly: the
`steamcmd` images run an update on **every** container start —

```sh
## Update server via SteamCMD if AUTO_UPDATE is 1 or not set
if [ -z ${AUTO_UPDATE} ] || [ "${AUTO_UPDATE}" == "1" ]; then
    if [ "${STEAM_USER}" == "" ]; then STEAM_USER=anonymous; fi
```

— note that an unset `AUTO_UPDATE` counts as on, and an empty user falls back to
`anonymous`, which cannot fetch a game that requires ownership. The server may still
start from the files it already has, while every boot fails to update. Deleting
credentials after install is only safe with `AUTO_UPDATE=0`, and that is a per-game
decision, not something a plugin can infer.

This plugin therefore keeps the value — it just stops it being readable.

**It is not protection against a compromised panel.** The panel holds the key; anything
that can run code as the panel can decrypt. What this defends against is casual exposure:
the Startup page, a database dump, a backup file, a screenshot.

## After changing which variables are managed

Restart the queue workers. The environment overrides are registered once per process, so
a long-lived worker keeps the old set — web requests pick it up immediately, background
jobs do not. Until they restart, a newly managed variable resolves to an empty value in
anything the queue builds.

The plugin does not do this for you on purpose: bouncing the queue is a heavier action
than a settings save should quietly take.

## Requirements

- Pelican Panel `v1.0.0-beta35` or newer
- Tested on `v1.0.0-beta36` and on `v1.0.0-rc.4` with Wings `v1.0.0-rc.3`

## License

[MIT](LICENSE)
