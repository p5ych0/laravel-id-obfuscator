<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Configuration;

use RuntimeException;

function random_int(int $min, int $max): never
{
    throw new RuntimeException('Random source unavailable.');
}
