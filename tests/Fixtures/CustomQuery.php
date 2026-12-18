<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;

final class CustomQuery extends Model
{
    use HasPublicId;

    protected $table = 'orders';

    public function resolveRouteBindingQuery(mixed $query, mixed $value, mixed $field = null): never
    {
        throw new LogicException('Doctor must never build a binding query.');
    }
}
