<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Rules\PublicIdExists;
use P5ych0\LaravelIdObfuscator\Rules\ValidPublicId;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\Order;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;
use ReflectionMethod;
use Sqids\Sqids;

final class SqidsFailureRoutesTest extends TestCase
{
    private string $blockedCode;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $upstream = new Sqids(SqidsSequenceCodec::ALPHABET, 8, []);
        $method = new ReflectionMethod($upstream, 'encodeNumbers');
        $blocked = [];
        for ($attempt = 0; $attempt <= strlen(SqidsSequenceCodec::ALPHABET); ++$attempt) {
            $blocked[] = $method->invoke($upstream, [1, 2, 42], $attempt);
        }
        $this->blockedCode = 'ord_2_' . $blocked[0];
        $app['config']->set('id-obfuscator.profiles.orders', [
            'prefix' => 'ord', 'tag' => 1, 'current' => 2,
            'versions' => [2 => ['driver' => 'sqids', 'min_length' => 8, 'blocklist' => $blocked]],
        ]);
    }

    public function testBlockedCodeFailsValidationAndBindingWithoutSqlOrServerError(): void
    {
        $this->assertRejected();
    }

    public function testRuntimeBlocklistFailureRetainsValidationHttpAndCliContracts(): void
    {
        $jit = ini_set('pcre.jit', '0');
        $limit = ini_get('pcre.backtrack_limit');
        try {
            config(['id-obfuscator.profiles.orders.versions.2.blocklist' => array_fill(0, 400, 'cYuM')]);
            $profile = app(Registry::class)->profile('orders');
            self::assertSame($this->blockedCode, $profile->encode(42));
            ini_set('pcre.backtrack_limit', '200');
            $this->assertRejected();
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }
    }

    private function assertRejected(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ([new ValidPublicId(Order::class), new PublicIdExists(Order::class)] as $rule) {
            self::assertFalse(Validator::make(['id' => $this->blockedCode], ['id' => [$rule]])->passes());
        }
        self::assertNull(Order::findByPublicId($this->blockedCode));
        $this->getJson('/orders/' . $this->blockedCode)->assertNotFound();
        self::assertCount(0, DB::getQueryLog());
        self::assertSame(2, Artisan::call('obfuscator:decode', [
            'profile' => 'orders', 'code' => $this->blockedCode, '--json' => true,
        ]));
        self::assertSame('NonCanonicalCode', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['type']);
        self::assertSame(1, Artisan::call('obfuscator:encode', ['profile' => 'orders', 'id' => '42', '--json' => true]));
        self::assertSame('EncodingFailure', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['type']);
    }
}
