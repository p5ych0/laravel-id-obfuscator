<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\ModelKey;

final class EncodeCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:encode {profile} {id} {--json}';
    protected $description = 'Encode one canonical positive decimal ID';
    protected function executeAction(): array
    {
        $id = ModelKey::integer($this->argument('id'));
        return ['code' => $this->laravel->make(Registry::class)->profile($this->argument('profile'))->encode($id)];
    }
    protected function textResult(array $result): string
    {
        return $result['code'];
    }
}
