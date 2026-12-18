<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use P5ych0\LaravelIdObfuscator\ModelProfiles;

final readonly class PublicIdExists implements ValidationRule
{
    public function __construct(private string $modelClass, private ?Closure $constrain = null)
    {
    }
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $profile = app(ModelProfiles::class)->for($this->modelClass);
        $id = is_string($value) ? $profile->tryDecode($value) : null;
        if ($id !== null) {
            $model = new $this->modelClass();
            $query = $model->newQuery()->where($model->getQualifiedKeyName(), '=', $id);
            if ($this->constrain !== null) {
                $query->where($this->constrain);
            }
            if ($query->exists()) {
                return;
            }
        }
        $fail('id-obfuscator::validation.public_id')->translate();
    }
}
