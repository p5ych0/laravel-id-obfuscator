<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Radix\Alphabet;

final class GenerateAlphabetCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:generate-alphabet {--base=62} {--json}';
    protected $description = 'Generate an alphabet for a standalone RadixCodec; configured formats stay fixed';

    protected function executeAction(): array
    {
        $characters = match ($this->option('base')) {
            '32' => Alphabet::BASE32,
            '58' => Alphabet::BASE58,
            '62' => Alphabet::BASE62,
            default => throw new InvalidValue('base: expected 32, 58 or 62.'),
        };
        for ($index = strlen($characters) - 1; $index > 0; --$index) {
            $swap = random_int(0, $index);
            [$characters[$index], $characters[$swap]] = [$characters[$swap], $characters[$index]];
        }
        $alphabet = Alphabet::fromString($characters);

        return ['alphabet' => $alphabet->characters, 'base' => $alphabet->base];
    }

    protected function textResult(array $result): string
    {
        return $result['alphabet'];
    }
}
