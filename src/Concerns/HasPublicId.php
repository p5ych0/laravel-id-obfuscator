<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\LaravelIdObfuscator\Exception\MissingModelKey;
use P5ych0\LaravelIdObfuscator\ModelKey;
use P5ych0\LaravelIdObfuscator\ModelProfiles;

/** @phpstan-require-extends Model */
trait HasPublicId
{
    protected function publicId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => ($this->getAttributes()[$this->getKeyName()] ?? null) === null ? null : $this->toPublicId(),
            set: static fn (): never => throw new LogicException('public_id is read-only.'),
        );
    }

    public function toPublicId(): string
    {
        $value = $this->getAttributes()[$this->getKeyName()] ?? null;
        if ($value === null) {
            throw new MissingModelKey('The model has no primary key.');
        }
        return app(ModelProfiles::class)->for(static::class)->encode(ModelKey::integer($value));
    }

    public static function decodePublicId(string $code): int
    {
        return app(ModelProfiles::class)->for(static::class)->decode($code);
    }

    public function scopeWherePublicId(Builder $query, string $code): Builder
    {
        return $query->where($this->getQualifiedKeyName(), '=', static::decodePublicId($code));
    }

    public function scopeWherePublicIdIn(Builder $query, array $codes): Builder
    {
        if (!array_is_list($codes) || count($codes) > 500) {
            throw new InvalidValue('Expected a list of at most 500 public IDs.');
        }
        $ids = app(ModelProfiles::class)->for(static::class)->decodeMany($codes);
        $query->whereIn($this->getQualifiedKeyName(), array_values(array_unique($ids)));
        return $query;
    }

    public static function findByPublicId(?string $code): ?static
    {
        if ($code === null) {
            return null;
        }
        try {
            $id = static::decodePublicId($code);
        } catch (InvalidCode) {
            return null;
        }
        $model = new static();
        return static::query()->where($model->getQualifiedKeyName(), '=', $id)->first();
    }

    public static function findByPublicIdOrFail(string $code): static
    {
        return static::findByPublicId($code) ?? throw (new ModelNotFoundException())->setModel(static::class);
    }
}
