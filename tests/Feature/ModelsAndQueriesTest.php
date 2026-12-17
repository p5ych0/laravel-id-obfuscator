<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\{DB, Validator};
use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\LaravelIdObfuscator\Exception\{MissingModelKey, UnsupportedModelKey};
use P5ych0\LaravelIdObfuscator\Rules\{ValidPublicId, PublicIdExists};
use P5ych0\LaravelIdObfuscator\Facades\Obfuscator;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\{Order, RestoreOrderJob, PlainOrder};
use LogicException;

final class ModelsAndQueriesTest extends TestCase
{
    public function testModelKeyAndQueueRestorationRemainNumeric(): void
    {
        $order = Order::findOrFail(42);
        self::assertSame('ord_1_0498N2nk5qABTh', $order->public_id);
        self::assertSame(Obfuscator::profile('orders')->encode(42), $order->toPublicId());
        self::assertSame(42, $order->getKey());
        self::assertSame(42, $order->getQueueableId());
        self::assertSame(7, (int) $order->project_id);
        self::assertSame(42, unserialize(serialize(new RestoreOrderJob($order)))->order->getKey());
        self::assertArrayNotHasKey('public_id', $order->toArray());
        self::assertNull((new Order())->public_id);
        self::assertSame('id', (new PlainOrder())->getRouteKeyName());
        $this->expectException(MissingModelKey::class);
        (new Order())->toPublicId();
    }
    public function testAccessorRejectsWrites(): void
    {
        $this->expectException(LogicException::class);
        $order = new Order();
        $order->public_id = 'anything';
    }
    public function testBatchUsesOneQueryAndPreservesConstraints(): void
    {
        $codes = Obfuscator::profile('orders')->encodeMany([42, 43, 42]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertSame([42, 43], Order::where('project_id', 7)->wherePublicIdIn($codes)->orderBy('id')->pluck('id')->all());
        self::assertCount(1, DB::getQueryLog());
        self::assertCount(0, Order::wherePublicIdIn([])->get());
        self::assertCount(0, Order::where('project_id', 8)->wherePublicIdIn($codes)->get());
        DB::flushQueryLog();
        try {
            Order::wherePublicIdIn([$codes[0], '42'])->get();
            self::fail('Expected failure');
        } catch (BatchFailure $error) {
            self::assertSame(1, $error->index);
        }
        self::assertCount(0, DB::getQueryLog());
    }
    public function testLookupAndValidationQueryBudgets(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertNull(Order::findByPublicId(null));
        self::assertNull(Order::findByPublicId('42'));
        $code = 'ord_1_0498N2nk5qABTh';
        self::assertTrue(Validator::make(['id' => $code], ['id' => [new ValidPublicId(Order::class)]])->passes());
        self::assertFalse(Validator::make(['id' => 42], ['id' => [new ValidPublicId(Order::class)]])->passes());
        self::assertCount(0, DB::getQueryLog());
        self::assertTrue(Validator::make(['id' => $code], ['id' => [new PublicIdExists(Order::class, fn ($q) => $q->where('project_id', 7))]])->passes());
        self::assertCount(1, DB::getQueryLog());
        self::assertFalse(Validator::make(['id' => $code], ['id' => [new PublicIdExists(Order::class, fn ($q) => $q->where('project_id', 8))]])->passes());
        self::assertSame(42, Order::findByPublicIdOrFail($code)->getKey());
    }
    public function testRawBigintValidationPrecedesEloquentCast(): void
    {
        foreach (['9223372036854775808', '042', 42.5, -1, 'uuid', [42]] as $value) {
            $order = new Order();
            $order->setRawAttributes(['id' => $value]);
            try {
                $order->toPublicId();
                self::fail('Invalid key accepted');
            } catch (UnsupportedModelKey) {
            }
        }
        $order = new Order();
        $order->setRawAttributes(['id' => (string) PHP_INT_MAX]);
        self::assertSame(PHP_INT_MAX, Order::decodePublicId($order->toPublicId()));
        Order::create(['id' => PHP_INT_MAX, 'project_id' => 7, 'tenant_id' => 1, 'slug' => 'maximum']);
        self::assertSame(PHP_INT_MAX, Order::findByPublicIdOrFail($order->toPublicId())->getKey());
    }
}
