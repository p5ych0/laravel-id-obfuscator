<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class Group extends Model
{
    public $timestamps = false;
    protected $guarded = [];
}
