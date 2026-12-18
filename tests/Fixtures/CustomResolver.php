<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use LogicException;

final class CustomResolver extends BindingOrder
{
    public function resolveRouteBinding(mixed $value, mixed $field = null): never
    {
        throw new LogicException('Doctor must never resolve a model.');
    }
}
