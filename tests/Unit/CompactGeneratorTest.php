<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Unit;

use P5ych0\IdObfuscator\Radix\Alphabet;
use P5ych0\LaravelIdObfuscator\Configuration\CompactGenerator;
use PHPUnit\Framework\TestCase;

final class CompactGeneratorTest extends TestCase
{
    public function testShuffleUsesInclusiveBoundsAndSwapsExactlyOncePerPosition(): void
    {
        $indices = [1, 2, 0];
        $next = static function (int $min, int $max) use (&$indices): int {
            self::assertSame(0, $min);
            self::assertSame(count($indices), $max);

            return array_shift($indices);
        };
        $result = (new CompactGenerator($next))->shuffle(Alphabet::fromString('0abC'));
        self::assertSame('C0ba', $result->characters);
        self::assertSame([], $indices);
    }

    public function testCandidatesMatchAnIndependentSieveForEveryBase(): void
    {
        $sieve = array_fill(0, 2342, true);
        for ($n = 2; $n <= 2341; ++$n) {
            for ($multiple = 2 * $n; $multiple <= 2341; $multiple += $n) {
                $sieve[$multiple] = false;
            }
        }
        $primes = array_keys(array_filter($sieve));
        $offsets = array_values(array_intersect($primes, range(1009, 2341)));
        self::assertCount(179, $offsets);
        self::assertSame($offsets, CompactGenerator::offsets());
        self::assertSame([17, 19, 23, 29, 31, 37, 41, 47], CompactGenerator::multipliers(43));
        for ($base = 2; $base <= 64; ++$base) {
            $expected = [];
            foreach (array_intersect($primes, range(17, 47)) as $prime) {
                $a = $base;
                $b = $prime;
                while ($b !== 0) {
                    [$a, $b] = [$b, $a % $b];
                }
                if ($a === 1) {
                    $expected[] = $prime;
                }
            }
            self::assertNotEmpty($expected);
            self::assertSame($expected, CompactGenerator::multipliers($base));
            self::assertGreaterThanOrEqual(196241958230952626, intdiv(PHP_INT_MAX - max($offsets), max($expected)));
        }
    }
}
