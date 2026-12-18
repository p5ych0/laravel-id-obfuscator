<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Configuration;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Radix\Alphabet;
use Symfony\Component\Console\Input\InputInterface;

/** @internal Validate command arguments without reading files or consuming randomness. */
final readonly class CompactOptions
{
    private function __construct(
        public ?Alphabet $alphabet,
        public bool $shuffle,
        public int|string|null $multiplier,
        public int|string|null $offset,
    ) {
    }

    public static function defaults(): self
    {
        return new self(null, false, null, null);
    }

    public static function fromInput(InputInterface $input): ?self
    {
        $compact = $input->getOption('short-url');
        $environment = $input->getOption('from-env');
        $shuffle = $input->getOption('shuffle-alphabet');
        $alphabet = self::argument($input, 'alphabet');
        $multiplier = self::argument($input, 'multiplier');
        $offset = self::argument($input, 'offset');
        if (!$compact && !$environment && !$shuffle && $alphabet === null && $multiplier === null && $offset === null) {
            return null;
        }
        if ($compact === $environment) {
            throw new InvalidValue('Choose one compact installation mode.');
        }

        try {
            $options = new self(
                $alphabet === null ? null : Alphabet::fromString($alphabet),
                $shuffle,
                self::number($multiplier),
                self::number($offset),
            );
        } catch (InvalidConfiguration $error) {
            throw new InvalidValue('Invalid compact parameters.', 0, $error);
        }
        if ($options->multiplier === 0) {
            throw new InvalidValue('The multiplier must be positive.');
        }

        return $options;
    }

    private static function argument(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);
        if ($value === null && !$input->hasParameterOption('--' . $name, true)) {
            return null;
        }
        if (!is_string($value) || $value === '') {
            throw new InvalidValue('Expected a nonempty option.');
        }

        return $value;
    }

    private static function number(?string $value): int|string|null
    {
        return $value === null || $value === 'prime' ? $value : IntegerParameter::parse($value);
    }
}
