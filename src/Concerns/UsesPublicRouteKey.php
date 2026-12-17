<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Model;
use P5ych0\IdObfuscator\Exception\InvalidCode;

/** @phpstan-require-extends Model */
trait UsesPublicRouteKey
{
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function resolveRouteBindingQuery(mixed $query, mixed $value, mixed $field = null): mixed
    {
        $key = $field ?? $this->getRouteKeyName();
        if (!in_array($key, ['public_id', $this->qualifyColumn('public_id')], true)) {
            return parent::resolveRouteBindingQuery($query, $value, $field);
        }
        if (!is_string($value)) {
            throw (new ModelNotFoundException())->setModel(static::class);
        }
        try {
            $id = static::decodePublicId($value);
        } catch (InvalidCode) {
            throw (new ModelNotFoundException())->setModel(static::class);
        }
        return $query->where($this->getQualifiedKeyName(), '=', $id);
    }
}
