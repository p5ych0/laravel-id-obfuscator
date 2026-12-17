<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Fixtures;

final class InstallFilesystemState
{
    public static bool $shortWrite = false;
    public static bool $linkFailure = false;
    public static ?string $concurrentContent = null;
}
