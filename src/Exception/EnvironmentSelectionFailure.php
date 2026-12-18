<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Exception;

use RuntimeException;

/** @internal Only the fixed diagnostic is safe to display. */
final class EnvironmentSelectionFailure extends RuntimeException
{
    public const DIAGNOSTIC = 'Cannot select the environment file. Specify one environment name without a path.';
}
