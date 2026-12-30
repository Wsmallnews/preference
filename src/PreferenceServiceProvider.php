<?php

namespace Wsmallnews\Preference;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Asset;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\Filesystem;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Wsmallnews\Preference\Commands\PreferenceInstallCommand;
use Wsmallnews\Preference\Commands\RebuildCountersCommand;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Concerns\RegistersSnConfig;
use Wsmallnews\Support\Features\Modules\Module;
use Wsmallnews\Support\Features\Modules\ModuleRegistry;
use Wsmallnews\Support\Features\Permission\PermissionGroup;
use Wsmallnews\Support\Features\Permission\PermissionRegistry;

class PreferenceServiceProvider extends PackageServiceProvider
{
    use RegistersSnConfig;

    public static string $name = 'sn-preference';

    public static string $viewNamespace = 'sn-preference';

    public function configurePackage(Package $package): void
    {
        $package->name(static::$name)
            ->hasCommands($this->getCommands())
            ->hasMigrations($this->getMigrations())
            ->hasTranslations()
            ->hasViews(static::$viewNamespace);
    }

    public function packageRegistered(): void
    {
        $this->registerSnConfig();

        // Module identity has no panel plugin; host applications register resources.
        ModuleRegistry::register(new Module(
            id: static::$name,
            namespace: 'Wsmallnews\\Preference',
            plugin: null,
        ));
    }

    public function packageBooted(): void
    {
        // 注册模型别名
        Relation::enforceMorphMap([
            'sn-preference' => Utils::getPreferenceModel(),
        ]);

        $registry = $this->app->make(PermissionRegistry::class);

        $registry->register(PermissionGroup::crud(
            module: static::$name,
            key: 'preference',
            label: fn (): string => __('sn-preference::preference.permissions.group'),
            abilities: ['viewAny'],
        ));

        // Asset Registration
        FilamentAsset::register(
            $this->getAssets(),
            $this->getAssetPackageName()
        );

        FilamentAsset::registerScriptData(
            $this->getScriptData(),
            $this->getAssetPackageName()
        );

        // Icon Registration
        FilamentIcon::register($this->getIcons());

        // Handle Stubs
        if (app()->runningInConsole() && is_dir(__DIR__ . '/../stubs/')) {
            foreach (app(Filesystem::class)->files(__DIR__ . '/../stubs/') as $file) {
                $this->publishes([
                    $file->getRealPath() => base_path("stubs/preference/{$file->getFilename()}"),
                ], 'preference-stubs');
            }
        }

        // 注册 livewire 命名空间（自动发现 src/Livewire/ 下的组件）
        Livewire::addNamespace(
            namespace: 'sn-preference',
            classNamespace: 'Wsmallnews\\Preference\\Livewire'
        );

        Livewire::addNamespace(
            namespace: 'sn-preference-fi-preference-components',
            classNamespace: 'Wsmallnews\\Preference\\Filament\\Pages\\Preference\\Components'
        );
    }

    protected function getAssetPackageName(): ?string
    {
        return 'wsmallnews/preference';
    }

    /**
     * @return array<Asset>
     */
    protected function getAssets(): array
    {
        return [
            // AlpineComponent::make('preference', __DIR__ . '/../resources/dist/components/preference.js'),
            // Css::make('preference-styles', __DIR__ . '/../resources/dist/preference.css'),
            // Js::make('preference-scripts', __DIR__ . '/../resources/dist/preference.js'),
        ];
    }

    /**
     * @return array<class-string>
     */
    protected function getCommands(): array
    {
        return [
            PreferenceInstallCommand::class,
            RebuildCountersCommand::class,
        ];
    }

    /**
     * @return array<string>
     */
    protected function getIcons(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getRoutes(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getScriptData(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getMigrations(): array
    {
        return [
            'create_sn_preferences_table',
        ];
    }
}
