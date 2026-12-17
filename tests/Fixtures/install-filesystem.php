<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use P5ych0\LaravelIdObfuscator\Tests\Fixtures\InstallFilesystemState;

use function file_put_contents as nativeFilePutContents;
use function fwrite as nativeFwrite;
use function link as nativeLink;

function fwrite(mixed $stream, string $data, ?int $length = null): int|false
{
    if (InstallFilesystemState::$shortWrite) {
        $data = substr($data, 0, 20);
    }

    return $length === null ? nativeFwrite($stream, $data) : nativeFwrite($stream, $data, $length);
}

function file_put_contents(string $filename, mixed $data, int $flags = 0, mixed $context = null): int|false
{
    if (InstallFilesystemState::$shortWrite && is_string($data)) {
        $data = substr($data, 0, 20);
    }

    return nativeFilePutContents($filename, $data, $flags, $context);
}

function link(string $target, string $link): bool
{
    if (InstallFilesystemState::$linkFailure) {
        return false;
    }
    if (InstallFilesystemState::$concurrentContent !== null) {
        nativeFilePutContents($link, InstallFilesystemState::$concurrentContent);
        InstallFilesystemState::$concurrentContent = null;
    }

    return nativeLink($target, $link);
}
