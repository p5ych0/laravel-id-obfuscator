<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use P5ych0\IdObfuscator\Registry;

final class InspectCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:inspect {profile} {--json}';
    protected $description = 'Inspect a public ID profile without accessing models';
    protected function executeAction(): array
    {
        $description = $this->laravel->make(Registry::class)->describe($this->argument('profile'));
        $description['min_id'] = (string) $description['min_id'];
        $description['max_id'] = (string) $description['max_id'];
        foreach ($description['version_details'] as &$version) {
            $version['min_id'] = (string) $version['min_id'];
            $version['max_id'] = (string) $version['max_id'];
        }
        unset($version);
        return $description;
    }
}
