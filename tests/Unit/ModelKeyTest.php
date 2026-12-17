<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Unit;

use P5ych0\LaravelIdObfuscator\ModelKey;
use P5ych0\LaravelIdObfuscator\Exception\UnsupportedModelKey;
use PHPUnit\Framework\TestCase;

final class ModelKeyTest extends TestCase
{
    public function testDecimalBoundaries(): void
    {
        foreach ([1, 42, 9007199254740991, 9007199254740992, 9007199254740993, PHP_INT_MAX] as $value) {
            self::assertSame($value, ModelKey::integer($value));
            self::assertSame($value, ModelKey::integer((string) $value));
        }
        foreach ([0, -1, 1.0, true, [], null, '', '0', '01', ' 1', '1 ', '+1', '1e3', '9223372036854775808', "1\n"] as $value) {
            try {
                ModelKey::integer($value);
                self::fail('Invalid key accepted');
            } catch (UnsupportedModelKey) {
                self::assertTrue(true);
            }
        }
    }
}
