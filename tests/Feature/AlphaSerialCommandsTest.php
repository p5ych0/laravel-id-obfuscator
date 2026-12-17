<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Facades\Obfuscator;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\Order;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class AlphaSerialCommandsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('id-obfuscator.profiles.tickets', [
            'current' => 1, 'versions' => [1 => ['driver' => 'serial-a3d7']],
        ]);
    }

    public function testFacadeContainerAndCommandsPreservePrintedNumbersAndBoundsWithoutSql(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $profile = app(Registry::class)->profile('tickets');
        self::assertSame($profile, Obfuscator::profile('tickets'));

        foreach ([1 => 'DBL 6518169', 7 => 'NHI 0075801', 42 => 'AXQ 2227521', 175760000000 => 'XSI 4500507'] as $id => $code) {
            self::assertSame($code, $profile->encode($id));
            self::assertSame($id, $profile->decode($code));
            self::assertSame(0, Artisan::call('obfuscator:encode', [
                'profile' => 'tickets', 'id' => (string) $id, '--json' => true,
            ]));
            self::assertSame(['code' => $code], $this->jsonOutput());
            self::assertSame(0, Artisan::call('obfuscator:decode', [
                'profile' => 'tickets', 'code' => $code, '--json' => true,
            ]));
            self::assertSame([
                'profile' => 'tickets', 'version' => 1, 'id' => (string) $id, 'is_current' => true,
            ], $this->jsonOutput());
        }

        self::assertSame(0, Artisan::call('obfuscator:encode', ['profile' => 'tickets', 'id' => '42']));
        self::assertSame("AXQ 2227521\n", Artisan::output());
        self::assertSame(0, Artisan::call('obfuscator:decode', ['profile' => 'tickets', 'code' => 'AXQ 2227521']));
        self::assertSame("42\n", Artisan::output());
        self::assertCount(0, DB::getQueryLog());
    }

    public function testDiagnosticsAndBenchmarkUseTheBoundedSerialDomainWithoutSql(): void
    {
        $config = config('id-obfuscator');
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertSame(0, Artisan::call('obfuscator:inspect', ['profile' => 'tickets', '--json' => true]));
        $description = $this->jsonOutput();
        self::assertSame('serial', $description['family']);
        self::assertSame('serial-a3d7', $description['driver']);
        self::assertSame('1', $description['min_id']);
        self::assertSame('175760000000', $description['max_id']);
        self::assertSame('1', $description['version_details'][1]['min_id']);
        self::assertSame('175760000000', $description['version_details'][1]['max_id']);
        self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
        self::assertTrue($this->jsonOutput()['ok']);

        foreach (['1', '3'] as $count) {
            self::assertSame(0, Artisan::call('obfuscator:benchmark', [
                'profile' => 'tickets', '--count' => $count, '--json' => true,
            ]));
            self::assertSame((int) $count, $this->jsonOutput()['count']);
        }
        foreach (['0', '100001'] as $count) {
            self::assertSame(2, Artisan::call('obfuscator:benchmark', [
                'profile' => 'tickets', '--count' => $count, '--json' => true,
            ]));
            self::assertSame(2, $this->jsonOutput()['status']);
        }
        self::assertSame($config, config('id-obfuscator'));
        self::assertCount(0, DB::getQueryLog());
    }

    public function testInvalidPrintedNumbersAndOutOfRangeIdsUseArgumentErrorsWithoutSql(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach (['0', '-1', '175760000001', '0175760000000'] as $id) {
            self::assertSame(2, Artisan::call('obfuscator:encode', [
                'profile' => 'tickets', 'id' => $id, '--json' => true,
            ]));
            self::assertSame(2, $this->jsonOutput()['status']);
        }
        foreach (['AAA0000000', 'aaa 0000000', 'AAA 000000', 'AAA 00000000', "AAA\t0000000", "AAA 0000000\n", "\u{0410}AA 0000000"] as $code) {
            self::assertSame(2, Artisan::call('obfuscator:decode', [
                'profile' => 'tickets', 'code' => $code, '--json' => true,
            ]));
            self::assertSame(2, $this->jsonOutput()['status']);
        }
        self::assertCount(0, DB::getQueryLog());
    }

    public function testPrintedProfileCannotBeMappedToAnHttpModel(): void
    {
        $this->expectException(InvalidConfiguration::class);
        new ModelProfiles(app(Registry::class), [Order::class => 'tickets']);
    }

    private function jsonOutput(): array
    {
        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
