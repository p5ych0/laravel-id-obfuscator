<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Facades;

use Illuminate\Support\Facades\Facade;
use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Registry;

/** @method static PublicIdCodec profile(?string $name = null) */
final class Obfuscator extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Registry::class;
    }
}
