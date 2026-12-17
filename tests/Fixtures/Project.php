<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\{Model, Builder, SoftDeletes};
use Illuminate\Database\Eloquent\Relations\{HasMany, BelongsToMany, HasManyThrough};
use P5ych0\LaravelIdObfuscator\Concerns\{HasPublicId, UsesPublicRouteKey};

final class Project extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;
    use SoftDeletes;
    public $timestamps = false;
    protected $guarded = [];
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', fn (Builder $q) => $q->where('projects.tenant_id', app(TenantContext::class)->id));
    }
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'order_project');
    }
    public function deliveries(): HasManyThrough
    {
        return $this->hasManyThrough(Order::class, Group::class, 'project_id', 'group_id');
    }
}
