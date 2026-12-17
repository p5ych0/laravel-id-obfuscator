<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

use Illuminate\Support\Facades\Gate;

final class ShowOrderController
{
    public function __invoke(Project $project, Order $order): OrderResource
    {
        Gate::authorize('view', $order);
        return new OrderResource($order);
    }
    public function member(Project $project, Order $member): OrderResource
    {
        Gate::authorize('view', $member);
        return new OrderResource($member);
    }
    public function delivery(Project $project, Order $delivery): OrderResource
    {
        Gate::authorize('view', $delivery);
        return new OrderResource($delivery);
    }
    public function order(Order $order): OrderResource
    {
        Gate::authorize('view', $order);
        return new OrderResource($order);
    }
    public function custom(CustomOrder $custom): array
    {
        return ['id' => $custom->toPublicId()];
    }
}
