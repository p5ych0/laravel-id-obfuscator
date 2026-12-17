<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use P5ych0\LaravelIdObfuscator\ModelProfiles;

final readonly class ValidPublicId implements ValidationRule
{
    public function __construct(private string $modelClass)
    {
    }
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $profile = app(ModelProfiles::class)->for($this->modelClass);
        if (!is_string($value) || !$profile->isValid($value)) {
            $fail('id-obfuscator::validation.public_id')->translate();
        }
    }
}
