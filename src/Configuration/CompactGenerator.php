<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Configuration;

use Closure;
use P5ych0\IdObfuscator\Radix\Alphabet;

/** @internal One-time choices for a new configuration. */
final readonly class CompactGenerator
{
    private Closure $random;

    public function __construct(?Closure $random = null)
    {
        $this->random = $random ?? random_int(...);
    }

    public function multiplier(Alphabet $alphabet): int
    {
        return $this->choose(self::multipliers($alphabet->base));
    }

    public function offset(): int
    {
        return $this->choose(self::offsets());
    }

    public function shuffle(Alphabet $alphabet): Alphabet
    {
        $characters = $alphabet->characters;
        for ($index = $alphabet->base - 1; $index > 0; --$index) {
            $swap = ($this->random)(0, $index);
            [$characters[$index], $characters[$swap]] = [$characters[$swap], $characters[$index]];
        }

        return Alphabet::fromString($characters);
    }

    /** @return list<int> */
    public static function multipliers(int $base): array
    {
        // A prime shares a divisor with the base exactly when it divides the base.
        return array_values(array_filter(
            self::primes(17, 47),
            static fn (int $prime): bool => $base % $prime !== 0,
        ));
    }

    /** @return list<int> */
    public static function offsets(): array
    {
        return self::primes(1009, 2341);
    }

    /** @param list<int> $candidates */
    private function choose(array $candidates): int
    {
        return $candidates[($this->random)(0, count($candidates) - 1)];
    }

    /** @return list<int> */
    private static function primes(int $minimum, int $maximum): array
    {
        $primes = [];
        for ($n = $minimum; $n <= $maximum; ++$n) {
            for ($d = 2; $d <= intdiv($n, $d); ++$d) {
                if ($n % $d === 0) {
                    continue 2;
                }
            }
            $primes[] = $n;
        }

        return $primes;
    }
}
