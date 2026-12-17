<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator;

use Illuminate\Support\ServiceProvider;
use Illuminate\Contracts\Foundation\Application;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Commands\BenchmarkCommand;
use P5ych0\LaravelIdObfuscator\Commands\GenerateAlphabetCommand;
use P5ych0\LaravelIdObfuscator\Commands\{InstallCommand, InspectCommand, EncodeCommand, DecodeCommand, DoctorCommand};

final class IdObfuscatorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Laravel's mergeConfigFrom merges only the top level: profiles are replaced as a unit.
        $this->mergeConfigFrom(__DIR__.'/../config/id-obfuscator.php', 'id-obfuscator');
        $this->app->singleton(Registry::class, static function (Application $app): Registry {
            $config = $app['config']->get('id-obfuscator');
            return Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']]);
        });
        $this->app->singleton(ModelProfiles::class, static fn (Application $app): ModelProfiles => new ModelProfiles(
            $app->make(Registry::class),
            $app['config']->get('id-obfuscator.models'),
        ));
    }
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'id-obfuscator');
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/id-obfuscator.php' => config_path('id-obfuscator.php')], 'id-obfuscator-config');
            $this->publishes([__DIR__.'/../resources/stubs/PublicIdResource.php.stub' => app_path('Http/Resources/PublicIdResource.php')], 'id-obfuscator-resource');
            $this->commands([
                InstallCommand::class,
                InspectCommand::class,
                EncodeCommand::class,
                DecodeCommand::class,
                DoctorCommand::class,
                BenchmarkCommand::class,
                GenerateAlphabetCommand::class,
            ]);
        }
    }
}
