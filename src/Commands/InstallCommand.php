<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use RuntimeException;

final class InstallCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:install {--json}';
    protected $description = 'Publish public ID configuration if it does not exist';
    protected function executeAction(): array
    {
        $path = config_path('id-obfuscator.php');
        if (file_exists($path) || is_link($path)) {
            return ['installed' => false, 'preserved' => true];
        }
        $content = file_get_contents(__DIR__.'/../../config/id-obfuscator.php');
        if ($content === false) {
            throw new RuntimeException('Cannot read configuration template.');
        }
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
}
