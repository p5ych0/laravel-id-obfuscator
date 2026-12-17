<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\DB;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\{Project, Order, CustomOrder, TenantContext};

final class RoutesTest extends TestCase
{
    public function testExactUrlAndAllThreeScopedRelations(): void
    {
        $project = Project::findOrFail(7);
        $order = Order::findOrFail(42);
        self::assertSame('/projects/prj_1_08H8p0LWgFH868/orders/ord_1_0498N2nk5qABTh', route('orders.show', compact('project', 'order'), false));
        foreach (['orders', 'members', 'deliveries'] as $relation) {
            $this->getJson('/projects/'.$project->public_id.'/'.$relation.'/'.$order->public_id)->assertOk()->assertExactJson(['data' => ['id' => $order->public_id, 'amount' => 100]]);
            $this->getJson('/projects/'.Project::findOrFail(8)->public_id.'/'.$relation.'/'.$order->public_id)->assertNotFound();
        }
    }
    public function testInvalidChildCodesDoNotQueryTargetTable(): void
    {
        $codes = ['42', 'ord_3_0498N2nk5qABTh', 'prj_1_08H2bLMhjrOiKi', 'ord_1_04909L2k6jVn8zu', 'ord_1_0498N2nk5qABTh!'];
        foreach ($codes as $code) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/projects/prj_1_08H8p0LWgFH868/orders/'.$code)->assertNotFound();
            self::assertCount(0, array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['query'], '"orders"')));
        }
    }
    public function testPolicyAndTenantIsolationInOneProcess(): void
    {
        $path = '/projects/prj_1_08H8p0LWgFH868/orders/ord_1_0498N2nk5qABTh';
        $this->getJson($path)->assertOk();
        app(TenantContext::class)->id = 2;
        $this->getJson($path)->assertNotFound();
        app(TenantContext::class)->id = 1;
        Order::findOrFail(42)->update(['allowed' => false]);
        $this->getJson($path)->assertForbidden();
    }
    public function testSoftDeletesAndExplicitKeysAndMissing(): void
    {
        $order = Order::findOrFail(42);
        self::assertSame('/slug/my-order', route('order.slug', ['order' => $order], false));
        $this->getJson('/slug/my-order')->assertOk();
        $this->getJson('/explicit/'.$order->public_id)->assertOk();
        $this->getJson('/custom/'.CustomOrder::findOrFail(42)->public_id)->assertOk();
        $this->getJson('/missing/42')->assertStatus(410)->assertExactJson(['missing' => true]);
        $order->delete();
        $path = '/projects/prj_1_08H8p0LWgFH868/orders/'.$order->public_id;
        $this->getJson($path)->assertNotFound();
        $this->getJson('/trashed'.$path)->assertOk();
    }
}
