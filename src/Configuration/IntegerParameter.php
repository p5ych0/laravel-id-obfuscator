<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Configuration;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;

/** @internal Parse environment and CLI integers without casting overflowing strings. */
final class IntegerParameter
{
    public static function parse(string $value, bool $hexadecimal = false): int
    {
        $base = 10;
        if ($hexadecimal && preg_match('/\A0x[0-9a-fA-F]+\z/', $value) === 1) {
            $base = 16;
            $value = strtolower(substr($value, 2));
        } elseif (preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) !== 1) {
            throw new InvalidConfiguration('Expected a canonical nonnegative integer parameter.');
        }
        $number = 0;
        foreach (str_split($value) as $character) {
            $digit = strpos('0123456789abcdef', $character);
            if ($digit === false || $number > intdiv(PHP_INT_MAX - $digit, $base)) {
                throw new InvalidConfiguration('Integer parameter is out of range.');
            }
            $number = $number * $base + $digit;
        }

        return $number;
    }
}
