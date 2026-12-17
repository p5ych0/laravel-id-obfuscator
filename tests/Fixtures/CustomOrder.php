<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use P5ych0\LaravelIdObfuscator\Concerns\{HasPublicId, UsesPublicRouteKey};

final class CustomOrder extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;
    public $timestamps = false;
    protected $guarded = [];
    protected $primaryKey = 'order_number';
}
