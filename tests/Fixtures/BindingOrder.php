<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;

/** @phpstan-consistent-constructor */
class BindingOrder extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;

    protected $table = 'orders';
}
