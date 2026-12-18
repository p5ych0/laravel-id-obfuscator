<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use Illuminate\Support\Env;
use P5ych0\LaravelIdObfuscator\Configuration\CompactOptions;
use P5ych0\LaravelIdObfuscator\Configuration\EnvironmentConfiguration;
use P5ych0\LaravelIdObfuscator\Exception\EnvironmentSelectionFailure;
use RuntimeException;

final class InstallCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:install
        {--from-env : Snapshot the selected environment file for public and tickets}
        {--short-url : Create only a compact public profile without importing environment settings}
        {--alphabet= : Ordered set of 2 to 64 unique URL-safe characters}
        {--shuffle-alphabet : Shuffle the selected alphabet once before installation}
        {--multiplier= : Positive decimal integer or prime}
        {--offset= : Nonnegative decimal integer or prime}
        {--json}';
    protected $description = 'Publish public ID configuration if it does not exist';
    protected $help = 'With --short-url or --from-env, choose compact settings once. '
        . 'A larger multiplier can reduce the maximum ID (floor((PHP_INT_MAX - offset) / multiplier)). '
        . 'Back up the file and deploy the same settings everywhere. Numeric-looking codes are possible.';

    protected function executeAction(): array
    {
        $options = CompactOptions::fromInput($this->input);
        $path = config_path('id-obfuscator.php');
        if (file_exists($path) || is_link($path)) {
            return ['installed' => false, 'preserved' => true];
        }
        return $this->publish($path, $this->configurationContent($options));
    }

    private function publish(string $path, string $content): array
    {
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true) && !is_dir(dirname($path))) {
            throw new RuntimeException('Cannot create configuration directory.');
        }
        $temporary = tempnam(dirname($path), '.id-obfuscator-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot stage configuration file.');
        }
        try {
            if (file_put_contents($temporary, $content) !== strlen($content)) {
                throw new RuntimeException('Cannot write configuration file.');
            }
            if (!chmod($temporary, 0666 & ~umask())) {
                throw new RuntimeException('Cannot set configuration permissions.');
            }
            // A hard link publishes complete bytes without replacing a concurrent writer's file.
            if (!@link($temporary, $path)) {
                if (file_exists($path) || is_link($path)) {
                    return ['installed' => false, 'preserved' => true];
                }
                throw new RuntimeException('Cannot publish configuration file.');
            }
        } finally {
            unlink($temporary);
        }
        return ['installed' => true, 'preserved' => false];
    }

    private function configurationContent(?CompactOptions $options): string
    {
        if ($options !== null) {
            $file = $this->option('from-env') ? $this->environmentPath() : null;

            return EnvironmentConfiguration::render($file, $options);
        }
        $content = file_get_contents(__DIR__ . '/../../config/id-obfuscator.php');
        if ($content === false) {
            throw new RuntimeException('Cannot read configuration template.');
        }

        return $content;
    }

    private function environmentPath(): string
    {
        if (
            !method_exists($this->laravel, 'environmentFilePath')
            || !method_exists($this->laravel, 'configurationIsCached')
        ) {
            throw new RuntimeException('Application does not expose its environment source.');
        }
        $path = $this->laravel->environmentFilePath();
        $requested = $this->option('env');
        // Laravel's bootstrap reads the first --env, Symfony's parsed option can be the last.
        if (
            $this->input->getParameterOption('--env', null, true) !== $requested
            || ($requested !== null && !self::validSuffix($requested))
        ) {
            throw new EnvironmentSelectionFailure();
        }
        // Without a cache Laravel already selected and loaded the file, including any fallback.
        if (!$this->laravel->configurationIsCached()) {
            return $path;
        }
        foreach ([$requested, Env::get('APP_ENV')] as $suffix) {
            if ($suffix === null || $suffix === '') {
                continue;
            }
            if (!self::validSuffix($suffix)) {
                throw new EnvironmentSelectionFailure();
            }
            if (str_ends_with($path, '.' . $suffix)) {
                return $path;
            }
            if (is_file($path . '.' . $suffix)) {
                return $path . '.' . $suffix;
            }
        }

        return $path;
    }

    private static function validSuffix(mixed $suffix): bool
    {
        return is_string($suffix) && preg_match('/\A[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z/', $suffix) === 1;
    }
}
