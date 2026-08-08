<?php

namespace WisdomIT\SecretVariables;

use App\Contracts\Plugins\HasPluginSettings;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\CheckboxList;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\DB;
use WisdomIT\SecretVariables\Models\ManagedVariable;
use WisdomIT\SecretVariables\Models\SecretVariable;

/**
 * Filament plugin contract, plus the settings screen.
 *
 * ⚠ Settings live behind the panel's own **Settings** button on the plugin list, not on a
 *   page of our own. That is where users look, and it is what `HasPluginSettings` is for.
 */
class SecretVariablesPlugin implements Plugin, HasPluginSettings
{
    public function getId(): string
    {
        return 'secret-variables';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    /** @return Component[] */
    public function getSettingsForm(): array
    {
        return [
            Section::make(trans('secret-variables::strings.section_managed'))
                ->description(trans('secret-variables::strings.section_managed_help'))
                ->schema([
                    CheckboxList::make('managed')
                        ->hiddenLabel()
                        // ⚠ Redundant on beta36 and **required** below it. beta36 added
                        //   getSettingsFormData() to HasPluginSettings and fills the form
                        //   with it (PluginResource: ->fillForm(...)); older panels have
                        //   no such call, so without a default the list renders empty —
                        //   and saving an empty list un-manages every variable. Keep this
                        //   until beta36 is the floor.
                        ->default(fn () => ManagedVariable::names())
                        ->options($this->variableOptions())
                        ->descriptions($this->variableDescriptions())
                        ->columns(2)
                        ->searchable()
                        ->bulkToggleable(),
                ]),
        ];
    }

    /** @return array<string, mixed> */
    public function getSettingsFormData(): array
    {
        return ['managed' => ManagedVariable::names()];
    }

    /** @param array<mixed, mixed> $data */
    public function saveSettings(array $data): void
    {
        ManagedVariable::sync((array) ($data['managed'] ?? []));
    }

    /**
     * Every env name the panel's eggs declare, so an admin picks rather than types.
     *
     * ⚠ Names, not ids. Eggs get re-imported and their variable rows are replaced; a name
     *   survives that, an id does not.
     *
     * @return array<string, string>
     */
    private function variableOptions(): array
    {
        return DB::table('egg_variables')
            ->select('env_variable')
            ->distinct()
            ->orderBy('env_variable')
            ->pluck('env_variable', 'env_variable')
            ->all();
    }

    /**
     * Tell the admin which variables already hold a value here — unticking one of those
     * is destructive, and the form should say so before they do it.
     *
     * @return array<string, string>
     */
    private function variableDescriptions(): array
    {
        $descriptions = SecretVariable::query()
            ->selectRaw('env_variable, count(*) as total')
            ->groupBy('env_variable')
            ->pluck('total', 'env_variable')
            ->map(fn ($total) => trans('secret-variables::strings.stored_on', ['count' => $total]))
            ->all();

        // Names that are credentials on the eggs Pelican ships. Marked, never ticked
        // automatically — managing a variable moves its value, which is not something to
        // do behind an admin's back.
        foreach ((array) config('secret-variables.suggested', []) as $name) {
            $descriptions[$name] = isset($descriptions[$name])
                ? $descriptions[$name] . ' · ' . trans('secret-variables::strings.suggested')
                : trans('secret-variables::strings.suggested');
        }

        return $descriptions;
    }
}
