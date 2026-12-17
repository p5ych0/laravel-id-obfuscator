<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Registry;
use RuntimeException;

final class BenchmarkCommand extends ObfuscatorCommand
{
    private const MAX_COUNT = 100000;
    private const SAMPLE_STEP = 65537;

    protected $signature = 'obfuscator:benchmark {profile} {--count=1000} {--json}';
    protected $description = 'Measure a deterministic batch of public IDs without database access';

    protected function executeAction(): array
    {
        $count = $this->sampleCount();
        $registry = $this->laravel->make(Registry::class);
        $name = $this->argument('profile');
        $profile = $registry->profile($name);
        $maximum = $registry->describe($name)['max_id'];
        $values = [];
        for ($index = 0; $index < $count; ++$index) {
            $values[] = match ($index) {
                0 => 1,
                1 => $maximum,
                default => (($index - 1) * self::SAMPLE_STEP) % $maximum + 1,
            };
        }

        memory_reset_peak_usage();
        $start = hrtime(true);
        $codes = $profile->encodeMany($values);
        $encoded = hrtime(true);
        $decoded = $profile->decodeMany($codes);
        $finished = hrtime(true);
        if ($decoded !== $values) {
            throw new RuntimeException('Benchmark round trip failed.');
        }

        return [
            'profile' => $name,
            'count' => $count,
            'encode_ms' => round(($encoded - $start) / 1e6, 3),
            'decode_ms' => round(($finished - $encoded) / 1e6, 3),
            'peak_bytes' => memory_get_peak_usage(true),
        ];
    }

    private function sampleCount(): int
    {
        $value = $this->option('count');
        if (
            !is_string($value)
            || preg_match('/\A[1-9][0-9]{0,5}\z/', $value) !== 1
            || (int) $value > self::MAX_COUNT
        ) {
            throw new InvalidValue('count: expected a canonical decimal integer between 1 and 100000.');
        }

        return (int) $value;
    }
}
