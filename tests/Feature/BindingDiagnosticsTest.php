<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\CustomQuery;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\CustomResolver;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\Group;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\InheritedOrder;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\PlainOrder;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class BindingDiagnosticsTest extends TestCase
{
    protected function defineEnvironment(mixed $app): void
    {
        parent::defineEnvironment($app);
        $config = $app['config']->get('id-obfuscator');
        $fixtures = [PlainOrder::class, InheritedOrder::class, CustomQuery::class, CustomResolver::class];
        foreach ($fixtures as $i => $class) {
            $name = 'extra' . $i;
            $config['models'][$class] = $name;
            $config['profiles'][$name] = [
                'prefix' => $name, 'tag' => $i + 10, 'current' => 1, 'versions' => [1 => ['driver' => 'radix-f1']],
            ];
        }
        $app['config']->set('id-obfuscator', $config);
    }

    public function testExplicitAccessorCannotBeUsedByDefaultBinding(): void
    {
        Route::get('/unsafe/{order:public_id}', static fn (PlainOrder $order) => $order);
        DB::enableQueryLog();
        self::assertSame(1, Artisan::call('obfuscator:doctor', ['--json' => true]));
        self::assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['status']);
        self::assertSame(1, Artisan::call('obfuscator:doctor'));
        self::assertStringContainsString('Environment or configuration check failed.', Artisan::output());
        self::assertSame([], DB::getQueryLog());
    }

    public function testKnownBindingsAndCustomHandlers(): void
    {
        // Testbench may register additional dynamic routes, including storage URLs.
        self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
        $baseline = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['unchecked_bindings'];
        foreach ($baseline as $entry) {
            self::assertStringStartsWith('storage/', $entry);
        }
        Route::get('/plain/{order}', static fn (PlainOrder $order) => $order);
        Route::get('/slugged/{order:slug}', static fn (PlainOrder $order) => $order);
        Route::get('/inherited/{child_order:public_id}', static fn (InheritedOrder $childOrder) => $childOrder);
        Schema::table('groups', static fn (Blueprint $table) => $table->string('public_id')->nullable());
        Route::get('/external/{row:public_id}', static fn (Group $row) => $row);
        Route::get('/custom-query/{item:public_id}', static fn (CustomQuery $item) => $item);
        Route::get('/resolver/{item}', static fn (CustomResolver $item) => $item);
        Route::bind('callback', static fn () => throw new LogicException('Unexpected callback.'));
        foreach (['get', 'post'] as $verb) {
            Route::$verb('/callback/{callback:public_id}', static fn (PlainOrder $callback) => $callback);
        }

        DB::enableQueryLog();
        foreach ([true, false] as $json) {
            self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => $json]));
            $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            self::assertEqualsCanonicalizing([
                ...$baseline, 'custom-query/{item}:item', 'resolver/{item}:item', 'callback/{callback}:callback',
            ], $result['unchecked_bindings']);
        }
        self::assertSame([], DB::getQueryLog());
    }

    public function testSerialInspectPassesThroughMetadataFromInstalledCore(): void
    {
        $expected = app(Registry::class)->describe('tickets');
        foreach (['min_id', 'max_id'] as $key) {
            $expected[$key] = (string) $expected[$key];
            foreach ($expected['version_details'] as $version => $details) {
                $expected['version_details'][$version][$key] = (string) $details[$key];
            }
        }
        self::assertSame(0, Artisan::call('obfuscator:inspect', ['profile' => 'tickets', '--json' => true]));
        self::assertSame($expected, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
    }
}
