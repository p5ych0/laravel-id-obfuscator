<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\{Model, Builder, SoftDeletes};
use P5ych0\LaravelIdObfuscator\Concerns\{HasPublicId, UsesPublicRouteKey};

final class Order extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;
    use SoftDeletes;
    public $timestamps = false;
    protected $guarded = [];
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', fn (Builder $q) => $q->where('orders.tenant_id', app(TenantContext::class)->id));
    }
}
