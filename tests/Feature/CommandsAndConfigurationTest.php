<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\{Artisan, DB, Route, Schema};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Console\{ConfigCacheCommand, RouteCacheCommand};
use P5ych0\IdObfuscator\Registry;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\{Order, Project, ShowOrderController, CustomOrder};

final class CommandsAndConfigurationTest extends TestCase
{
    public function testCommandsUseStableJsonAndExitCodesWithoutSql(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertSame(0, Artisan::call('obfuscator:decode', ['profile' => 'orders', 'code' => 'ord_1_0498N2nk5qABTh', '--json' => true]));
        self::assertSame(['profile' => 'orders', 'version' => 1, 'id' => '42', 'is_current' => true], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(0, Artisan::call('obfuscator:encode', ['profile' => 'orders', 'id' => '42']));
        self::assertSame("ord_1_0498N2nk5qABTh\n", Artisan::output());
        self::assertSame(0, Artisan::call('obfuscator:inspect', ['profile' => 'orders', '--json' => true]));
        self::assertSame('url', json_decode(Artisan::output(), true)['family']);
        self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
        self::assertTrue(json_decode(Artisan::output(), true)['ok']);
        self::assertCount(0, DB::getQueryLog());
        foreach (['042', '9223372036854775808', '-1', '0', '42\n'] as $id) {
            self::assertSame(2, Artisan::call('obfuscator:encode', ['profile' => 'orders', 'id' => $id, '--json' => true]));
            self::assertSame(2, json_decode(Artisan::output(), true)['status']);
        }
        self::assertSame(2, Artisan::call('obfuscator:decode', ['profile' => 'orders', 'code' => '42', '--json' => true]));
        self::assertSame(2, Artisan::call('obfuscator:inspect', ['profile' => 'unknown', '--json' => true]));
    }
    public function testInstallIsIdempotentAndNeverChangesEnvironment(): void
    {
        $path = config_path('id-obfuscator.php');
        $old = is_file($path) ? file_get_contents($path) : null;
        $env = is_file(base_path('.env')) ? file_get_contents(base_path('.env')) : null;
        try {
            if (is_file($path)) {
                unlink($path);
            }
            self::assertSame(0, Artisan::call('obfuscator:install', ['--json' => true]));
            self::assertTrue(json_decode(Artisan::output(), true)['installed']);
            file_put_contents($path, "<?php return ['custom' => true];\n");
            $hash = hash_file('sha256', $path);
            self::assertSame(0, Artisan::call('obfuscator:install', ['--json' => true]));
            self::assertTrue(json_decode(Artisan::output(), true)['preserved']);
            self::assertSame($hash, hash_file('sha256', $path));
            self::assertSame($env, is_file(base_path('.env')) ? file_get_contents(base_path('.env')) : null);
        } finally {
            if ($old === null) {
                @unlink($path);
            } else {
                file_put_contents($path, $old);
            }
        }
    }
    public function testDoctorDetectsExplicitPrimaryKeyAndOnlyInspectsSchemaOnRequest(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->string('public_id')->nullable());
        self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
        self::assertSame(1, Artisan::call('obfuscator:doctor', ['--schema' => true, '--json' => true]));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('public_id'));
        Route::get('/unsafe/{custom:order_number}', [ShowOrderController::class, 'custom']);
        self::assertSame(1, Artisan::call('obfuscator:doctor', ['--json' => true]));
    }
    public function testExplicitMappingAndProfileCollisionsFail(): void
    {
        $registry = app(Registry::class);
        foreach ([['unknown' => 'orders'], [Order::class => 'tickets'], [Order::class => 'orders', Project::class => 'orders']] as $models) {
            try {
                new ModelProfiles($registry, $models);
                self::fail('Invalid map accepted');
            } catch (InvalidConfiguration) {
            }
        }
        $this->expectException(InvalidConfiguration::class);
        (new ModelProfiles($registry, []))->for(Order::class);
    }
    public function testAllVersionMigrationPhasesKeepTheSameScopedModel(): void
    {
        $config = config('id-obfuscator');
        $config['profiles']['orders']['versions'][2] = ['driver' => 'sqids', 'min_length' => 8, 'blocklist' => []];
        foreach ([1, 2, 1] as $current) {
            $config['profiles']['orders']['current'] = $current;
            config(['id-obfuscator' => $config]);
            app()->forgetInstance(Registry::class);
            app()->forgetInstance(ModelProfiles::class);
            $expected = $current === 1 ? 'ord_1_0498N2nk5qABTh' : 'ord_2_cYuiauwM';
            self::assertSame($expected, Order::findOrFail(42)->toPublicId());
            foreach (['ord_1_0498N2nk5qABTh', 'ord_2_cYuiauwM'] as $code) {
                $this->getJson('/projects/prj_1_08H8p0LWgFH868/orders/'.$code)->assertOk();
                $this->getJson('/projects/'.Project::findOrFail(8)->public_id.'/orders/'.$code)->assertNotFound();
            }
            self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
        }
    }
    public function testCompiledRoutesAndSerializedConfigurationPreserveResults(): void
    {
        $config = config('id-obfuscator');
        $path = tempnam(sys_get_temp_dir(), 'obfuscator-config-');
        try {
            file_put_contents($path, '<?php return '.var_export($config, true).';');
            config(['id-obfuscator' => require $path]);
            app()->forgetInstance(Registry::class);
            app()->forgetInstance(ModelProfiles::class);
            $routes = app('router')->getRoutes();
            foreach ($routes as $route) {
                $route->prepareForSerialization();
            }
            app('router')->setCompiledRoutes($routes->compile());
            self::assertSame('ord_1_0498N2nk5qABTh', Order::findOrFail(42)->public_id);
            $this->getJson('/projects/prj_1_08H8p0LWgFH868/orders/ord_1_0498N2nk5qABTh')->assertOk();
        } finally {
            unlink($path);
        }
    }
}
