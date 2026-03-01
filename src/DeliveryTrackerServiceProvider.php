<?php

namespace DeliveryTracker;

use Illuminate\Support\ServiceProvider;

class DeliveryTrackerServiceProvider extends ServiceProvider
{
    /**
     * Register services
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/delivery-tracker.php',
            'delivery-tracker'
        );

        $this->app->singleton(DeliveryTracker::class, function ($app) {
            return new DeliveryTracker();
        });
    }

    /**
     * Bootstrap services
     */
    public function boot(): void
    {
        // Publish config
        $this->publishes([
            __DIR__.'/../config/delivery-tracker.php' => config_path('delivery-tracker.php'),
        ], 'delivery-tracker-config');

        // Publish migrations
        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'delivery-tracker-migrations');

        // Load migrations if running in console
        if ($this->app->runningInConsole()) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }
    }
}
