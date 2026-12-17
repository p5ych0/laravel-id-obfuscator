<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class CommandInputTest extends TestCase
{
    public function testMissingRequiredArgumentsKeepTheJsonAndExitContract(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ([
            ['obfuscator:benchmark', []],
            ['obfuscator:inspect', []],
            ['obfuscator:encode', []],
            ['obfuscator:encode', ['profile' => 'orders']],
            ['obfuscator:decode', []],
            ['obfuscator:decode', ['profile' => 'orders']],
        ] as [$command, $arguments]) {
            self::assertSame(2, Artisan::call($command, $arguments + ['--json' => true]));
            $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(2, $result['status']);
            self::assertSame('InvalidValue', $result['type']);
        }
        self::assertCount(0, DB::getQueryLog());
    }

    public function testInputBindingErrorsHonorJsonEvenAfterTheInvalidOption(): void
    {
        self::assertSame(2, Artisan::call('obfuscator:benchmark', [
            'profile' => 'orders', '--unexpected' => 'private-input', '--json' => true,
        ]));
        $output = Artisan::output();
        self::assertSame(2, json_decode($output, true, flags: JSON_THROW_ON_ERROR)['status']);
        self::assertStringNotContainsString('private-input', $output);

        self::assertSame(2, Artisan::call('obfuscator:benchmark --unexpected=private-input --json'));
        $output = Artisan::output();
        self::assertSame(2, json_decode($output, true, flags: JSON_THROW_ON_ERROR)['status']);
        self::assertStringNotContainsString('private-input', $output);
    }

    public function testPlainMissingArgumentErrorsAndNativeHelpStillWork(): void
    {
        self::assertSame(2, Artisan::call('obfuscator:benchmark'));
        self::assertSame(2, Artisan::call('obfuscator:encode', ['profile' => 'orders']));
        self::assertSame(0, Artisan::call('obfuscator:benchmark', ['--help' => true]));
        $output = Artisan::output();
        self::assertStringContainsString('obfuscator:benchmark', $output);
        self::assertStringContainsString('profile', $output);
    }
}
