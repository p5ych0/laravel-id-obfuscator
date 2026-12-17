<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

final class OrderPolicy
{
    public function view(?object $user, Order $order): bool
    {
        return (bool) $order->getAttribute('allowed');
    }
}
