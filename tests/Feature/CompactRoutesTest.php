<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use P5ych0\LaravelIdObfuscator\Rules\PublicIdExists;
use P5ych0\LaravelIdObfuscator\Rules\ValidPublicId;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\CustomOrder;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\Order;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\Project;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\TenantContext;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class CompactRoutesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        foreach (['orders', 'projects', 'custom'] as $name) {
            $app['config']->set('id-obfuscator.profiles.'.$name, [
                'current' => 1,
                'versions' => [1 => [
                    'driver' => 'short-url',
                    'alphabet' => 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i',
                    'multiplier' => 47,
                    'offset' => 2341,
                ]],
            ]);
        }
    }

    public function testExactCompactUrlAndScopedRelationsUseTheSelectedModelContext(): void
    {
        $project = Project::findOrFail(7);
        $order = Order::findOrFail(42);
        self::assertSame('qvj', $project->public_id);
        self::assertSame('E09', $order->public_id);
        self::assertSame('/projects/qvj/orders/E09', route('orders.show', compact('project', 'order'), false));
        self::assertSame('uw0', Project::findOrFail(8)->public_id);
        self::assertSame('Ffc', Order::findOrFail(43)->public_id);
        foreach (['orders', 'members', 'deliveries'] as $relation) {
            $this->getJson('/projects/qvj/'.$relation.'/E09')
                ->assertOk()->assertExactJson(['data' => ['id' => 'E09', 'amount' => 100]]);
            $this->getJson('/projects/uw0/'.$relation.'/E09')->assertNotFound();
        }

        // Compact codes carry no model tag; the route selects the model explicitly.
        self::assertSame('E09', CustomOrder::findOrFail(42)->public_id);
        $this->getJson('/custom/E09')->assertOk()->assertExactJson(['id' => 'E09']);
    }

    public function testMalformedCodesAndNumericFallbackDoNotQueryTheTarget(): void
    {
        DB::enableQueryLog();
        foreach (['E09!', '42', 'vrcc'] as $code) {
            DB::flushQueryLog();
            $this->getJson('/projects/qvj/orders/'.$code)->assertNotFound();
            self::assertCount(0, array_filter(
                DB::getQueryLog(),
                static fn (array $query): bool => str_contains($query['query'], '"orders"'),
            ));
        }
    }

    public function testCompactCodesPreserveTenantIsolationAndPolicyChecks(): void
    {
        $path = '/projects/qvj/orders/E09';
        $this->getJson($path)->assertOk();
        app(TenantContext::class)->id = 2;
        $this->getJson($path)->assertNotFound();
        app(TenantContext::class)->id = 1;
        $this->getJson($path)->assertOk();
        Order::findOrFail(42)->update(['allowed' => false]);
        $this->getJson($path)->assertForbidden();
    }

    public function testAValidTypoCanIdentifyAnotherOrderButCannotBypassAccessRestrictions(): void
    {
        Order::create([
            'id' => 59, 'project_id' => 7, 'group_id' => 3, 'tenant_id' => 1,
            'slug' => 'another-valid-order', 'amount' => 5900, 'allowed' => true,
        ]);
        self::assertSame(42, Order::decodePublicId('E09'));
        self::assertSame(59, Order::decodePublicId('t09'));
        self::assertTrue(Validator::make(['id' => 't09'], ['id' => [
            new ValidPublicId(Order::class),
            new PublicIdExists(Order::class, static fn (Builder $query): Builder => $query->where('project_id', 7)),
        ]])->passes());
        $path = '/projects/qvj/orders/t09';
        $this->getJson($path)->assertOk()->assertExactJson(['data' => ['id' => 't09', 'amount' => 5900]]);
        $this->getJson('/projects/uw0/orders/t09')->assertNotFound();
        app(TenantContext::class)->id = 2;
        $this->getJson($path)->assertNotFound();
        app(TenantContext::class)->id = 1;
        Order::findOrFail(59)->update(['allowed' => false]);
        $this->getJson($path)->assertForbidden();
    }

    public function testCompactLookupsAndValidationRetainTheirQueryBudgets(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertNull(Order::findByPublicId(null));
        self::assertNull(Order::findByPublicId('42'));
        self::assertTrue(Validator::make(['id' => 'E09'], ['id' => [new ValidPublicId(Order::class)]])->passes());
        self::assertFalse(Validator::make(['id' => 'E09!'], ['id' => [new ValidPublicId(Order::class)]])->passes());
        self::assertCount(0, DB::getQueryLog());

        foreach ([7 => true, 8 => false] as $projectId => $expected) {
            DB::flushQueryLog();
            $rule = new PublicIdExists(Order::class, static fn (Builder $query): Builder => $query->where('project_id', $projectId));
            self::assertSame($expected, Validator::make(['id' => 'E09'], ['id' => [$rule]])->passes());
            self::assertCount(1, DB::getQueryLog());
        }
        DB::flushQueryLog();
        self::assertSame(42, Order::findByPublicIdOrFail('E09')->getKey());
        self::assertCount(1, DB::getQueryLog());
    }

    public function testCompactBatchQueriesDeduplicateWithoutLosingConstraints(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $codes = ['E09', 'Ffc', 'E09'];
        self::assertSame([42, 43], Order::where('project_id', 7)->wherePublicIdIn($codes)->orderBy('id')->pluck('id')->all());
        self::assertCount(1, DB::getQueryLog());
        self::assertCount(0, Order::where('project_id', 8)->wherePublicIdIn($codes)->get());
        self::assertCount(0, Order::wherePublicIdIn([])->get());
        DB::flushQueryLog();
        try {
            Order::wherePublicIdIn(['E09', 'E09!'])->get();
            self::fail('An invalid batch member was accepted.');
        } catch (BatchFailure $error) {
            self::assertSame(1, $error->index);
        }
        self::assertCount(0, DB::getQueryLog());
    }

    public function testDoctorAndBenchmarkHandleDomainsSmallerThanTheirUsualSamples(): void
    {
        $this->app->make(Router::class)->setRoutes(new RouteCollection());
        $definitions = [
            ['driver' => 'short-url', 'alphabet' => '01', 'multiplier' => PHP_INT_MAX, 'offset' => 0],
            ['driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 3, 'letters' => false],
        ];
        DB::enableQueryLog();
        foreach ($definitions as $definition) {
            config(['id-obfuscator' => [
                'default' => 'tiny',
                'profiles' => ['tiny' => ['current' => 1, 'versions' => [1 => $definition]]],
                'models' => [],
            ]]);
            $this->app->forgetInstance(Registry::class);
            $this->app->forgetInstance(ModelProfiles::class);
            DB::flushQueryLog();

            self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
            self::assertTrue(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['ok']);
            self::assertSame(0, Artisan::call('obfuscator:benchmark', ['profile' => 'tiny', '--count' => '32', '--json' => true]));
            self::assertSame(32, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['count']);
            self::assertCount(0, DB::getQueryLog());
        }
    }
}
