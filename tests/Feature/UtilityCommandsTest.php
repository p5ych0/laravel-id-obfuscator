<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use P5ych0\IdObfuscator\Radix\Alphabet;
use P5ych0\IdObfuscator\Radix\RadixCodec;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class UtilityCommandsTest extends TestCase
{
    public function testBenchmarkReportsVerifiedBatchesWithoutQueriesOrConfigurationChanges(): void
    {
        $config = config('id-obfuscator');
        $registry = app(Registry::class);
        DB::enableQueryLog();
        DB::flushQueryLog();

        foreach (['orders', 'tickets'] as $name) {
            self::assertSame(0, Artisan::call('obfuscator:benchmark', [
                'profile' => $name, '--count' => '3', '--json' => true,
            ]));
            $result = $this->jsonOutput();
            self::assertSame(['profile', 'count', 'encode_ms', 'decode_ms', 'peak_bytes'], array_keys($result));
            self::assertSame($name, $result['profile']);
            self::assertSame(3, $result['count']);
            self::assertGreaterThanOrEqual(0, $result['encode_ms']);
            self::assertGreaterThanOrEqual(0, $result['decode_ms']);
            self::assertIsInt($result['peak_bytes']);
            self::assertGreaterThan(0, $result['peak_bytes']);
        }

        self::assertCount(0, DB::getQueryLog());
        self::assertSame($config, config('id-obfuscator'));
        self::assertSame($registry, app(Registry::class));
        self::assertSame('ord_1_0498N2nk5qABTh', $registry->profile('orders')->encode(42));
    }

    public function testBenchmarkSupportsTheDefaultAndBothCountBoundsAndSqids(): void
    {
        self::assertSame(0, Artisan::call('obfuscator:benchmark', ['profile' => 'orders']));
        self::assertSame(1000, $this->jsonOutput()['count']);

        foreach (['1', '100000'] as $count) {
            self::assertSame(0, Artisan::call('obfuscator:benchmark', [
                'profile' => 'orders', '--count' => $count, '--json' => true,
            ]));
            self::assertSame((int) $count, $this->jsonOutput()['count']);
        }

        config(['id-obfuscator.profiles.orders.versions.2' => [
            'driver' => 'sqids', 'min_length' => 8, 'blocklist' => [],
        ], 'id-obfuscator.profiles.orders.current' => 2]);
        app()->forgetInstance(Registry::class);
        self::assertSame(0, Artisan::call('obfuscator:benchmark', [
            'profile' => 'orders', '--count' => '3', '--json' => true,
        ]));
        self::assertSame(3, $this->jsonOutput()['count']);
    }

    public function testBenchmarkRejectsInvalidArgumentsBeforeAnyQuery(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach (['', '0', '-1', '+1', '01', '1.0', '1e3', ' 1', "1\n", '100001', '999999999999999999999999'] as $count) {
            self::assertSame(2, Artisan::call('obfuscator:benchmark', [
                'profile' => 'orders', '--count' => $count, '--json' => true,
            ]));
            self::assertSame(2, $this->jsonOutput()['status']);
        }
        self::assertSame(2, Artisan::call('obfuscator:benchmark', [
            'profile' => 'unknown', '--json' => true,
        ]));
        self::assertSame(2, $this->jsonOutput()['status']);
        self::assertSame(2, Artisan::call('obfuscator:benchmark', [
            'profile' => 'orders', '--count' => '0',
        ]));
        self::assertCount(0, DB::getQueryLog());
    }

    public function testBenchmarkReportsConfigurationErrorsWithoutChangingThem(): void
    {
        config(['id-obfuscator.profiles.orders.current' => 99]);
        app()->forgetInstance(Registry::class);
        self::assertSame(1, Artisan::call('obfuscator:benchmark', [
            'profile' => 'orders', '--json' => true,
        ]));
        self::assertSame(1, $this->jsonOutput()['status']);
        self::assertSame(99, config('id-obfuscator.profiles.orders.current'));
    }

    public function testGeneratedAlphabetsAreValidPermutationsAndLeaveProfilesUnchanged(): void
    {
        $config = config('id-obfuscator');
        $registry = app(Registry::class);
        DB::enableQueryLog();
        DB::flushQueryLog();

        foreach ([32 => Alphabet::BASE32, 58 => Alphabet::BASE58, 62 => Alphabet::BASE62] as $base => $expected) {
            self::assertSame(0, Artisan::call('obfuscator:generate-alphabet', [
                '--base' => (string) $base, '--json' => true,
            ]));
            $result = $this->jsonOutput();
            self::assertSame(['alphabet', 'base'], array_keys($result));
            self::assertSame($base, $result['base']);
            $this->assertPermutation($expected, $result['alphabet']);
            $codec = new RadixCodec(Alphabet::fromString($result['alphabet']));
            foreach ([0, 42, PHP_INT_MAX] as $value) {
                self::assertSame($value, $codec->decode($codec->encode($value)));
            }
        }

        self::assertCount(0, DB::getQueryLog());
        self::assertSame($config, config('id-obfuscator'));
        self::assertSame($registry, app(Registry::class));
        self::assertSame('ord_1_0498N2nk5qABTh', $registry->profile('orders')->encode(42));
    }

    public function testAlphabetTextOutputUsesTheDefaultBaseWithoutAConfiguredRegistry(): void
    {
        config(['id-obfuscator' => []]);
        app()->forgetInstance(Registry::class);
        self::assertSame(0, Artisan::call('obfuscator:generate-alphabet'));
        $output = Artisan::output();
        self::assertSame(63, strlen($output));
        self::assertSame("\n", substr($output, -1));
        $this->assertPermutation(Alphabet::BASE62, substr($output, 0, -1));
        self::assertFalse(app()->resolved(Registry::class));
        self::assertSame([], config('id-obfuscator'));
    }

    public function testAlphabetGenerationRejectsUnsupportedBases(): void
    {
        foreach (['', '0', '16', '64', '062', '+62', '62.0', ' 62', "62\n", '999999999999999999999'] as $base) {
            self::assertSame(2, Artisan::call('obfuscator:generate-alphabet', [
                '--base' => $base, '--json' => true,
            ]));
            self::assertSame(2, $this->jsonOutput()['status']);
        }
        self::assertSame(2, Artisan::call('obfuscator:generate-alphabet', ['--base' => '16']));
    }

    private function jsonOutput(): array
    {
        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertPermutation(string $expected, string $actual): void
    {
        $expectedBytes = str_split($expected);
        $actualBytes = str_split($actual);
        sort($expectedBytes);
        sort($actualBytes);
        self::assertSame($expectedBytes, $actualBytes);
    }
}
