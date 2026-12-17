<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests;

use Illuminate\Database\Schema\Blueprint;
use LogicException;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\{Schema, Gate};
use Orchestra\Testbench\TestCase as Orchestra;
use P5ych0\LaravelIdObfuscator\IdObfuscatorServiceProvider;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\{Project, Order, Group, CustomOrder, OrderPolicy, ShowOrderController, TenantContext};

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [IdObfuscatorServiceProvider::class];
    }
    protected function defineEnvironment($app): void
    {
        if (getenv('DB_CONNECTION') === 'pgsql' && (getenv('DB_DATABASE') ?: 'obfuscator_test') !== 'obfuscator_test') {
            throw new LogicException('PostgreSQL integration tests require the disposable obfuscator_test database.');
        }
        $app['config']->set('database.default', 'testing');
        $connection = getenv('DB_CONNECTION') === 'pgsql' ? [
            'driver' => 'pgsql', 'host' => getenv('DB_HOST') ?: 'postgres', 'port' => 5432,
            'database' => getenv('DB_DATABASE') ?: 'obfuscator_test', 'username' => getenv('DB_USERNAME') ?: 'obfuscator',
            'password' => getenv('DB_PASSWORD') ?: 'local-tests-only', 'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public',
        ] : ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        $app['config']->set('database.connections.testing', $connection);
        $app['config']->set('id-obfuscator', [
            'default' => 'orders',
            'profiles' => [
                'orders' => ['prefix' => 'ord', 'tag' => 1, 'current' => 1, 'versions' => [1 => ['driver' => 'radix-f1']]],
                'projects' => ['prefix' => 'prj', 'tag' => 2, 'current' => 1, 'versions' => [1 => ['driver' => 'radix-f1']]],
                'custom' => ['prefix' => 'cus', 'tag' => 3, 'current' => 1, 'versions' => [1 => ['driver' => 'radix-f1']]],
                'tickets' => ['current' => 1, 'versions' => [1 => ['driver' => 'serial-f1']]],
            ],
            'models' => [Order::class => 'orders', Project::class => 'projects', CustomOrder::class => 'custom'],
        ]);
        $app->singleton(TenantContext::class);
    }
    protected function defineRoutes($router): void
    {
        $router->middleware('web')->group(function (Router $router): void {
            $router->get('/projects/{project}/orders/{order}', ShowOrderController::class)->scopeBindings()->name('orders.show');
            $router->get('/projects/{project}/members/{member}', [ShowOrderController::class, 'member'])->scopeBindings();
            $router->get('/projects/{project}/deliveries/{delivery}', [ShowOrderController::class, 'delivery'])->scopeBindings();
            $router->get('/trashed/projects/{project}/orders/{order}', ShowOrderController::class)->scopeBindings()->withTrashed();
            $router->get('/orders/{order}', [ShowOrderController::class, 'order'])->name('order.single');
            $router->get('/slug/{order:slug}', [ShowOrderController::class, 'order'])->name('order.slug');
            $router->get('/explicit/{order:public_id}', [ShowOrderController::class, 'order']);
            $router->get('/custom/{custom}', [ShowOrderController::class, 'custom']);
            $router->get('/missing/{order}', [ShowOrderController::class, 'order'])->missing(fn () => response()->json(['missing' => true], 410));
        });
    }
    protected function setUp(): void
    {
        parent::setUp();
        // Only Testbench's dedicated testing connection is touched.
        foreach (['order_project', 'orders', 'groups', 'projects', 'custom_orders'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('projects', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->integer('tenant_id');
            $table->softDeletes();
        });
        Schema::create('groups', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->bigInteger('project_id');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->bigInteger('project_id');
            $table->bigInteger('group_id')->nullable();
            $table->integer('tenant_id');
            $table->string('slug');
            $table->integer('amount')->default(100);
            $table->boolean('allowed')->default(true);
            $table->softDeletes();
        });
        Schema::create('order_project', function (Blueprint $table): void {
            $table->bigInteger('order_id');
            $table->bigInteger('project_id');
        });
        Schema::create('custom_orders', function (Blueprint $table): void {
            $table->bigInteger('order_number')->primary();
        });
        Project::create(['id' => 7, 'tenant_id' => 1]);
        Project::create(['id' => 8, 'tenant_id' => 1]);
        Group::create(['id' => 3, 'project_id' => 7]);
        Order::create(['id' => 42, 'project_id' => 7, 'group_id' => 3, 'tenant_id' => 1, 'slug' => 'my-order']);
        Order::create(['id' => 43, 'project_id' => 7, 'group_id' => 3, 'tenant_id' => 1, 'slug' => 'another-order']);
        Project::findOrFail(7)->members()->attach(42);
        CustomOrder::create(['order_number' => 42]);
        Gate::policy(Order::class, OrderPolicy::class);
    }
}
