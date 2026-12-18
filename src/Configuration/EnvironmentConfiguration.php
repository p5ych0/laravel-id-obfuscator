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
use P5ych0\IdObfuscator\Registry;

/** @internal Builds a validated configuration snapshot without changing environment state. */
final class EnvironmentConfiguration
{
    private const DEFAULT_ALPHABET = 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i';

    public static function render(string $environmentFile): string
    {
        if (!is_file($environmentFile) || !is_readable($environmentFile)) {
            throw new InvalidConfiguration('A readable application environment file is required.');
        }
        $content = file_get_contents($environmentFile);
        if ($content === false) {
            throw new InvalidConfiguration('Cannot read the application environment file.');
        }
        $values = self::parse($content);
        $config = [
            'default' => 'public',
            'profiles' => [
                'public' => ['current' => 1, 'versions' => [1 => [
                    'driver' => 'short-url',
                    'alphabet' => self::value($values, 'OBFUSCATOR_CHARS', self::DEFAULT_ALPHABET),
                    'multiplier' => self::integer(self::value($values, 'OBFUSCATOR_SIMPLE', '47')),
                    'offset' => self::integer(self::value($values, 'OBFUSCATOR_ADD', '2341')),
                ]]],
                'tickets' => ['current' => 1, 'versions' => [1 => [
                    'driver' => 'serial-feistel',
                    ...self::feistel($values),
                ]]],
            ],
            'models' => [],
        ];
        Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']]);

        return "<?php\n\ndeclare(strict_types=1);\n\nreturn ".var_export($config, true).";\n";
    }

    /**
     * @param array<string, string|null> $values
     * @return array{key: int, mask: int, letters: bool, letter_count: int, digit_count: int}
     */
    private static function feistel(array $values): array
    {
        $letters = self::boolean(self::value($values, 'FEISTEL_MODE', 'true'));
        $letterCount = self::integer(self::value($values, 'FEISTEL_LETTER_COUNT', '3'));
        $digitCount = self::integer(self::value($values, 'FEISTEL_DIGIT_COUNT', '7'));
        $defaultMask = $letters ? match ([$letterCount, $digitCount]) {
            [2, 6] => '0x3FFF',
            [2, 7] => '0xFFFF',
            [3, 6] => '0x1FFFF',
            [3, 7] => '0x3FFFF',
            default => throw new InvalidConfiguration('Expected two or three letters and six or seven digits.'),
        } : '0x3FFFF';

        return [
            'key' => self::integer(self::value($values, 'FEISTEL_KEY', '0xDC1FA093'), true),
            'mask' => self::integer(self::value($values, 'FEISTEL_MASK', $defaultMask), true),
            'letters' => $letters,
            'letter_count' => $letterCount,
            'digit_count' => $digitCount,
        ];
    }

    /** @return array<string, string|null> */
    private static function parse(string $content): array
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

    /** @param array<string, string|null> $values */
    private static function value(array $values, string $name, string $default): string
    {
        $process = getenv($name);
        if ($process !== false) {
            return $process;
        }
        foreach ([$_SERVER, $_ENV, $values] as $source) {
            if (array_key_exists($name, $source)) {
                if (!is_string($source[$name])) {
                    throw new InvalidConfiguration('Environment parameters must be strings.');
                }

                return $source[$name];
            }
        }

        return $default;
    }

    private static function integer(string $value, bool $hexadecimal = false): int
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
                throw new InvalidConfiguration('Integer environment parameter is out of range.');
            }
            $number = $number * $base + $digit;
        }

        return $number;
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
