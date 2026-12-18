<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Configuration;

use Dotenv\Loader\Loader;
use Dotenv\Parser\Parser;
use Dotenv\Repository\Adapter\ArrayAdapter;
use Dotenv\Repository\Adapter\EnvConstAdapter;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\Adapter\ServerConstAdapter;
use Dotenv\Repository\RepositoryBuilder;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Radix\Alphabet;
use P5ych0\IdObfuscator\Registry;
use SensitiveParameter;

/** @internal A new instance is built for each installation, never held by the registry. */
final readonly class EnvironmentConfiguration
{
    private const DEFAULT_ALPHABET = 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i';

    /** @param array<string, string|null>|null $values */
    private function __construct(private ?array $values, private CompactOptions $options)
    {
    }

    public static function render(?string $environmentFile, ?CompactOptions $options = null): string
    {
        $values = $environmentFile === null ? null : self::read($environmentFile);
        $snapshot = new self($values, $options ?? CompactOptions::defaults());

        return $snapshot->contents();
    }

    private function contents(): string
    {
        $profiles = ['public' => ['current' => 1, 'versions' => [1 => $this->compact()]]];
        if ($this->values !== null) {
            $tickets = ['driver' => 'serial-feistel', ...$this->feistel()];
            $profiles['tickets'] = ['current' => 1, 'versions' => [1 => $tickets]];
        }
        $config = ['default' => 'public', 'profiles' => $profiles, 'models' => []];
        Registry::fromArray(['default' => 'public', 'profiles' => $profiles]);

        return "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n";
    }

    /** @return array{driver: string, alphabet: string, multiplier: int, offset: int} */
    private function compact(): array
    {
        $generator = new CompactGenerator();
        $alphabet = $this->options->alphabet
            ?? Alphabet::fromString($this->value('OBFUSCATOR_CHARS', self::DEFAULT_ALPHABET));
        $multiplier = $this->options->multiplier ?? $this->integer('OBFUSCATOR_SIMPLE', '47');
        $offset = $this->options->offset ?? $this->integer('OBFUSCATOR_ADD', '2341');

        if ($multiplier === 'prime') {
            $multiplier = $generator->multiplier($alphabet);
        }
        if ($offset === 'prime') {
            $offset = $generator->offset();
        }
        if (
            ($this->options->multiplier !== null || $this->options->offset !== null)
            && $multiplier > 0 && $offset > PHP_INT_MAX - $multiplier
        ) {
            throw new InvalidValue('The selected parameters leave no room for an ID.');
        }

        return [
            'driver' => 'short-url',
            'alphabet' => ($this->options->shuffle ? $generator->shuffle($alphabet) : $alphabet)->characters,
            'multiplier' => $multiplier,
            'offset' => $offset,
        ];
    }

    /** @return array<string, string|null> */
    private static function read(string $environmentFile): array
    {
        if (!is_file($environmentFile) || !is_readable($environmentFile)) {
            throw new InvalidConfiguration('A readable application environment file is required.');
        }
        $content = file_get_contents($environmentFile);
        if ($content === false) {
            throw new InvalidConfiguration('Cannot read the application environment file.');
        }

        return self::parse($content);
    }

    /**
     * @return array{key: int, mask: int, letters: bool, letter_count: int, digit_count: int}
     */
    private function feistel(): array
    {
        $letters = self::boolean($this->value('FEISTEL_MODE', 'true'));
        $letterCount = $this->integer('FEISTEL_LETTER_COUNT', '3');
        $digitCount = $this->integer('FEISTEL_DIGIT_COUNT', '7');
        $defaultMask = $letters ? match ([$letterCount, $digitCount]) {
            [2, 6] => '0x3FFF',
            [2, 7] => '0xFFFF',
            [3, 6] => '0x1FFFF',
            [3, 7] => '0x3FFFF',
            default => throw new InvalidConfiguration('Expected two or three letters and six or seven digits.'),
        } : '0x3FFFF';

        return [
            'key' => $this->integer('FEISTEL_KEY', '0xDC1FA093', true),
            'mask' => $this->integer('FEISTEL_MASK', $defaultMask, true),
            'letters' => $letters,
            'letter_count' => $letterCount,
            'digit_count' => $digitCount,
        ];
    }

    /** @return array<string, string|null> */
    private static function parse(#[SensitiveParameter] string $content): array
    {
        $repository = RepositoryBuilder::createWithNoAdapters()
            ->addReader(PutenvAdapter::class)
            ->addReader(ServerConstAdapter::class)
            ->addReader(EnvConstAdapter::class)
            ->addAdapter(ArrayAdapter::class)
            ->immutable()
            ->make();

        return (new Loader())->load($repository, (new Parser())->parse($content));
    }

    private function value(string $name, string $default): string
    {
        // An empty file accepts process overrides. Standalone compact mode imports nothing.
        if ($this->values === null) {
            return $default;
        }
        $process = getenv($name);
        if ($process !== false) {
            return $process;
        }
        foreach ([$_SERVER, $_ENV, $this->values] as $source) {
            if (array_key_exists($name, $source)) {
                if (!is_string($source[$name])) {
                    throw new InvalidConfiguration('Environment parameters must be strings.');
                }

                return $source[$name];
            }
        }

        return $default;
    }

    private function integer(string $name, string $default, bool $hexadecimal = false): int
    {
        return IntegerParameter::parse($this->value($name, $default), $hexadecimal);
    }

    private static function boolean(string $value): bool
    {
        return match (strtolower($value)) {
            'true', '(true)', '1' => true,
            'false', '(false)', '0' => false,
            default => throw new InvalidConfiguration('Expected a boolean Feistel mode.'),
        };
    }
}
