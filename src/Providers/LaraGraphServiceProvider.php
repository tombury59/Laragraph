<?php

namespace LaraGraph\Providers;

use Illuminate\Support\ServiceProvider;
use LaraGraph\Services\ModelScanner;
use LaraGraph\Services\RelationParser;
use LaraGraph\Services\SchemaBuilder;
use LaraGraph\Services\N1Detector;

class LaraGraphServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Merge default config
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/laragraph.php',
            'laragraph'
        );

        // Bind services into the container
        $this->app->singleton(ModelScanner::class, fn($app) => new ModelScanner(
            config('laragraph.models_path', app_path('Models')),
            config('laragraph.excluded_models', [])
        ));

        $this->app->singleton(RelationParser::class, fn() => new RelationParser());

        $this->app->singleton(SchemaBuilder::class, fn($app) => new SchemaBuilder(
            $app->make(ModelScanner::class),
            $app->make(RelationParser::class)
        ));

        $this->app->singleton(N1Detector::class, fn() => new N1Detector());
    }

    public function boot(): void
    {
        // Only boot in local environment
        if (! $this->isLocalEnvironment()) {
            return;
        }

        // Load routes
        $this->loadRoutesFrom(__DIR__ . '/../../routes/laragraph.php');

        // Load views
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'laragraph');

        // Publish assets & config
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/laragraph.php' => config_path('laragraph.php'),
            ], 'laragraph-config');

            $this->publishes([
                __DIR__ . '/../../resources/css' => public_path('vendor/laragraph/css'),
                __DIR__ . '/../../resources/js'  => public_path('vendor/laragraph/js'),
            ], 'laragraph-assets');
        }

        // Register N+1 middleware if enabled
        if (config('laragraph.n1_detection', false)) {
            $this->app->make(N1Detector::class)->boot();
        }
    }

    private function isLocalEnvironment(): bool
    {
        return in_array(
            $this->app->environment(),
            config('laragraph.allowed_environments', ['local'])
        );
    }
}
