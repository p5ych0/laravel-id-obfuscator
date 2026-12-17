<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use P5ych0\IdObfuscator\Registry;

final class DecodeCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:decode {profile} {code} {--json}';
    protected $description = 'Decode a public ID without accessing models';
    protected function executeAction(): array
    {
        $decoded = $this->laravel->make(Registry::class)->profile($this->argument('profile'))->decodeDetailed($this->argument('code'));
        return ['profile' => $decoded->profile, 'version' => $decoded->version, 'id' => (string) $decoded->id, 'is_current' => $decoded->isCurrent];
    }
    protected function textResult(array $result): string
    {
        return $result['id'];
    }
}
