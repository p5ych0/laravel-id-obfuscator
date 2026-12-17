<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator;

use P5ych0\LaravelIdObfuscator\Exception\UnsupportedModelKey;

/** Conversion occurs before Eloquent casts can truncate an invalid database key. */
final class ModelKey
{
    public static function integer(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A[1-9][0-9]*\z/D', $value) === 1) {
            $max = (string) PHP_INT_MAX;
            if (strlen($value) < strlen($max) || (strlen($value) === strlen($max) && strcmp($value, $max) <= 0)) {
                return (int) $value;
            }
        }
        throw new UnsupportedModelKey('The model key must be a positive signed 64-bit integer.');
    }
}
