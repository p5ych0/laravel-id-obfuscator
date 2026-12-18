<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\TestCase;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Facades\Obfuscator;
use P5ych0\LaravelIdObfuscator\IdObfuscatorServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;

final class FeistelWidthCommandsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [IdObfuscatorServiceProvider::class];
    }

    public static function layouts(): iterable
    {
        yield [2, 6, 0x3FFF, 268435455, 'IF 475096'];
        yield [2, 7, 0xFFFF, 4294967295, 'CI 5836012'];
        yield [3, 6, 0x1FFFF, 17179869183, 'KJA 787919'];
        yield [3, 7, 0x3FFFF, 68719476735, 'DAP 3146072'];
        yield [2, 6, 3, 15, null];
    }

    #[DataProvider('layouts')]
    public function testCommandsAndFacadeUseTheConfiguredLayoutAndBound(int $letters, int $digits, int $mask, int $maximum, ?string $expected): void
    {
        $this->app['config']->set('id-obfuscator', [
            'default' => 'tickets',
            'profiles' => ['tickets' => ['current' => 1, 'versions' => [1 => [
                'driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => $mask,
                'letters' => true, 'letter_count' => $letters, 'digit_count' => $digits,
            ]]]],
            'models' => [],
        ]);
        $profile = app(Registry::class)->profile('tickets');
        self::assertSame($profile, Obfuscator::profile('tickets'));
        if ($expected !== null) {
            self::assertSame($expected, $profile->encode(42));
        }
        self::assertSame(0, Artisan::call('obfuscator:inspect', ['profile' => 'tickets', '--json' => true]));
        $description = $this->jsonOutput();
        self::assertSame(str_repeat('A', $letters).' '.str_repeat('9', $digits), $description['format']);
        self::assertSame((string) $maximum, $description['max_id']);
        self::assertFalse($description['checksum']);
        self::assertFalse($description['embedded_version']);
        foreach (array_unique([1, min(42, $maximum), $maximum]) as $id) {
            self::assertSame(0, Artisan::call('obfuscator:encode', ['profile' => 'tickets', 'id' => (string) $id, '--json' => true]));
            $code = $this->jsonOutput()['code'];
            self::assertMatchesRegularExpression('/\A[A-Z]{'.$letters.'} [0-9]{'.$digits.'}\z/', $code);
            self::assertSame($profile->encode($id), $code);
            self::assertSame(0, Artisan::call('obfuscator:decode', ['profile' => 'tickets', 'code' => $code, '--json' => true]));
            self::assertSame((string) $id, $this->jsonOutput()['id']);
        }
        self::assertSame(0, Artisan::call('obfuscator:doctor', ['--json' => true]));
        self::assertTrue($this->jsonOutput()['ok']);
        self::assertSame(0, Artisan::call('obfuscator:benchmark', ['profile' => 'tickets', '--count' => '17', '--json' => true]));
        self::assertSame(17, $this->jsonOutput()['count']);
        self::assertSame(2, Artisan::call('obfuscator:encode', ['profile' => 'tickets', 'id' => (string) ($maximum + 1), '--json' => true]));
        foreach ([str_repeat('A', $letters + 1).' '.str_repeat('0', $digits), str_repeat('A', $letters).' '.str_repeat('0', $digits - 1)] as $malformed) {
            self::assertSame(2, Artisan::call('obfuscator:decode', ['profile' => 'tickets', 'code' => $malformed, '--json' => true]));
        }
    }

    private function jsonOutput(): array
    {
        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
