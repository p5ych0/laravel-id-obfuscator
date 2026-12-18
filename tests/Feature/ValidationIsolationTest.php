<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use P5ych0\LaravelIdObfuscator\Rules\PublicIdExists;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\Order;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\TenantContext;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class ValidationIsolationTest extends TestCase
{
    public function testOrConstraintsCannotValidateAnUnrelatedRecord(): void
    {
        $rule = new PublicIdExists(Order::class, static fn (Builder $query): Builder =>
            $query->where('project_id', 8)->orWhere('slug', 'another-order'));
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ([42 => false, 43 => true, 999 => false] as $id => $expected) {
            self::assertSame($expected, Validator::make(
                ['id' => (new Order(['id' => $id]))->toPublicId()], ['id' => [$rule]],
            )->passes());
        }
        self::assertCount(3, DB::getQueryLog());
    }

    public function testGroupedConstraintsPreserveTenantAndSoftDeleteScopes(): void
    {
        $rule = new PublicIdExists(Order::class, static fn (Builder $query): Builder =>
            $query->where('project_id', 7)->orWhere('slug', 'another-order'));
        $code = Order::findOrFail(43)->toPublicId();
        self::assertTrue(Validator::make(['id' => $code], ['id' => [$rule]])->passes());
        app(TenantContext::class)->id = 2;
        self::assertFalse(Validator::make(['id' => $code], ['id' => [$rule]])->passes());
        app(TenantContext::class)->id = 1;
        Order::findOrFail(43)->delete();
        self::assertFalse(Validator::make(['id' => $code], ['id' => [$rule]])->passes());
    }
}
