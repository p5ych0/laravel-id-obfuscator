<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;

final class PlainOrder extends Model
{
    use HasPublicId;
    public $timestamps = false;
    protected $table = 'orders';
}
