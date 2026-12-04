<?php

namespace Webwizardsusa\Tus;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Webwizardsusa\Tus\Commands\PruneCommand;

/**
 * Registers the config (`config/tus.php`), translations, views (the `<x-tus::upload>` component), the TUS routes,
 * the Upload Profile registry and `tus:prune`. The migration is only published (`--tag=tus-migrations`), and the
 * browser script with `--tag=tus-assets`. With Filament installed, the TusUpload field's Alpine components
 * (plain and FilePond) and stylesheet are registered for `filament:assets`.
 */
class TusServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('tus')
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews()
            ->hasRoute('tus')
            ->hasAssets()
            ->hasMigration('create_tus_uploads_table')
            ->hasCommand(PruneCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Tus::class);
    }

    public function packageBooted(): void
    {
        if (class_exists(FilamentAsset::class)) {
            FilamentAsset::register([
                AlpineComponent::make('tus-upload', __DIR__.'/../resources/dist/tus-upload-field.js'),
                AlpineComponent::make('tus-upload-filepond', __DIR__.'/../resources/dist/tus-upload-filepond.js'),
                Css::make('tus-upload', __DIR__.'/../resources/dist/tus-upload-field.css'),
            ], 'webwizardsusa/laravel-tus');
        }
    }
}
