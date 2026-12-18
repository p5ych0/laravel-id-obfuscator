<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\TestCase;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Configuration\CompactGenerator;
use P5ych0\LaravelIdObfuscator\IdObfuscatorServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;

final class EnvironmentInstallTest extends TestCase
{
    private const KEYS = ['OBFUSCATOR_CHARS', 'OBFUSCATOR_SIMPLE', 'OBFUSCATOR_ADD', 'FEISTEL_KEY', 'FEISTEL_MASK', 'FEISTEL_MODE', 'FEISTEL_LETTER_COUNT', 'FEISTEL_DIGIT_COUNT', 'APP_CONFIG_CACHE'];
    private string $directory;
    private string $configPath;
    private string $environmentPath;
    private string $environmentFile;
    private array $savedEnvironment = [];

    protected function getPackageProviders($app): array
    {
        return [IdObfuscatorServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/p5id-env-install-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
        mkdir($this->directory.'/config');
        $this->configPath = $this->app->configPath();
        $this->environmentPath = $this->app->environmentPath();
        $this->environmentFile = $this->app->environmentFile();
        $this->app->useConfigPath($this->directory.'/config');
        $this->app->useEnvironmentPath($this->directory)->loadEnvironmentFrom('.env.test-command');
        foreach (self::KEYS as $key) {
            $this->savedEnvironment[$key] = [getenv($key), array_key_exists($key, $_SERVER), $_SERVER[$key] ?? null, array_key_exists($key, $_ENV), $_ENV[$key] ?? null];
            putenv($key);
            unset($_SERVER[$key], $_ENV[$key]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnvironment as $key => [$process, $serverExists, $server, $envExists, $env]) {
            putenv($process === false ? $key : $key.'='.$process);
            unset($_SERVER[$key], $_ENV[$key]);
            if ($serverExists) {
                $_SERVER[$key] = $server;
            }
            if ($envExists) {
                $_ENV[$key] = $env;
            }
        }
        $this->app->useConfigPath($this->configPath);
        $this->app->useEnvironmentPath($this->environmentPath)->loadEnvironmentFrom($this->environmentFile);
        foreach (glob($this->directory.'/config/*') as $file) {
            unlink($file);
        }
        foreach (glob($this->directory.'/config/.id-obfuscator-*') as $file) {
            unlink($file);
        }
        foreach (glob($this->directory.'/*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        @unlink($this->directory.'/.env.test-command');
        rmdir($this->directory.'/config');
        rmdir($this->directory);
        parent::tearDown();
    }

    public function testDefaultsProduceDirectlyLoadableConfigurationWithoutMutatingEnvironment(): void
    {
        $content = "# Application-specific environment file\nUNRELATED_PRIVATE_VALUE=not-copied\n";
        file_put_contents($this->app->environmentFilePath(), $content);
        $before = $this->environmentDigest();
        self::assertSame(0, $this->install());
        self::assertSame(['installed' => true, 'preserved' => false], $this->jsonOutput());
        $file = config_path('id-obfuscator.php');
        $config = require $file;
        self::assertSame([], $config['models']);
        $registry = Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']]);
        self::assertSame('E09', $registry->profile()->encode(42));
        self::assertSame('DAP 3146072', $registry->profile('tickets')->encode(42));
        self::assertSame(42, $registry->profile('tickets')->decode('DAP 3146072'));
        self::assertSame($content, file_get_contents($this->app->environmentFilePath()));
        self::assertSame($before, $this->environmentDigest());
        self::assertStringNotContainsString('not-copied', file_get_contents($file));
        self::assertStringNotContainsString('env(', file_get_contents($file));
        self::assertStringNotContainsString('not-copied', Artisan::output());
    }

    public function testQuotedAlphabetHexParametersAndProcessOverridesAreResolvedOnce(): void
    {
        file_put_contents($this->app->environmentFilePath(), <<<'ENV'
OBFUSCATOR_CHARS="0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz_-"
OBFUSCATOR_SIMPLE=47
OBFUSCATOR_ADD=2341
FEISTEL_KEY=0xDC1FA093
FEISTEL_MASK=0xFF
FEISTEL_MODE="false"
ENV);
        putenv('OBFUSCATOR_SIMPLE=13');
        $_SERVER['OBFUSCATOR_ADD'] = '100';
        $_ENV['FEISTEL_MASK'] = '0xFFF';
        self::assertSame(0, $this->install());
        $config = require config_path('id-obfuscator.php');
        $short = $config['profiles']['public']['versions'][1];
        $feistel = $config['profiles']['tickets']['versions'][1];
        self::assertSame('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz_-', $short['alphabet']);
        self::assertSame(13, $short['multiplier']);
        self::assertSame(100, $short['offset']);
        self::assertSame(0xDC1FA093, $feistel['key']);
        self::assertSame(0xFFF, $feistel['mask']);
        self::assertFalse($feistel['letters']);
        $profile = Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']])->profile('tickets');
        self::assertMatchesRegularExpression('/\A[0-9]{8}\z/', $profile->encode(42));
        self::assertSame(42, $profile->decode($profile->encode(42)));
        putenv('OBFUSCATOR_SIMPLE=19');
        file_put_contents($this->app->environmentFilePath(), 'FEISTEL_KEY=invalid');
        self::assertSame($config, require config_path('id-obfuscator.php'));
    }

    public function testInstallationReadsEnvironmentFileWhenConfigurationIsCached(): void
    {
        $cache = $this->directory.'/cached-config.php';
        $_ENV['APP_CONFIG_CACHE'] = $cache;
        $_SERVER['APP_CONFIG_CACHE'] = $cache;
        putenv('APP_CONFIG_CACHE='.$cache);
        file_put_contents($cache, "<?php return ['unchanged' => true];\n");
        $this->app->forgetInstance('config_loaded_from_cache');
        self::assertTrue($this->app->configurationIsCached());
        file_put_contents($this->app->environmentFilePath(), "OBFUSCATOR_ADD=3000\nFEISTEL_LETTER_COUNT=2\nFEISTEL_DIGIT_COUNT=6\n");
        self::assertSame(0, $this->install());
        $config = require config_path('id-obfuscator.php');
        self::assertSame(3000, $config['profiles']['public']['versions'][1]['offset']);
        self::assertSame(2, $config['profiles']['tickets']['versions'][1]['letter_count']);
        self::assertSame(6, $config['profiles']['tickets']['versions'][1]['digit_count']);
        self::assertSame(0x3FFF, $config['profiles']['tickets']['versions'][1]['mask']);
        self::assertSame(['unchanged' => true], require $cache);
    }

    public function testExistingConfigurationIsPreservedBeforeReadingAnyEnvironment(): void
    {
        $content = "<?php return ['application' => true];\n";
        file_put_contents(config_path('id-obfuscator.php'), $content);
        self::assertSame(0, $this->install());
        self::assertSame(['installed' => false, 'preserved' => true], $this->jsonOutput());
        self::assertSame($content, file_get_contents(config_path('id-obfuscator.php')));
    }

    public static function printedLayouts(): iterable
    {
        yield 'two letters six digits' => [2, 6, 0x3FFF, 268435455, 'IF 475096'];
        yield 'two letters seven digits' => [2, 7, 0xFFFF, 4294967295, 'CI 5836012'];
        yield 'three letters six digits' => [3, 6, 0x1FFFF, 17179869183, 'KJA 787919'];
        yield 'three letters seven digits' => [3, 7, 0x3FFFF, 68719476735, 'DAP 3146072'];
    }

    #[DataProvider('printedLayouts')]
    public function testPrintedWidthsSelectSafeDefaultsAndSurviveCacheAndRepeatedInstallation(int $letters, int $digits, int $mask, int $maximum, string $expected): void
    {
        $content = "FEISTEL_LETTER_COUNT=$letters\nFEISTEL_DIGIT_COUNT=$digits\n";
        file_put_contents($this->app->environmentFilePath(), $content);
        $before = $this->environmentDigest();
        self::assertSame(0, $this->install());
        self::assertSame($before, $this->environmentDigest());
        $file = config_path('id-obfuscator.php');
        $config = require $file;
        $settings = $config['profiles']['tickets']['versions'][1];
        self::assertSame($letters, $settings['letter_count']);
        self::assertSame($digits, $settings['digit_count']);
        self::assertSame($mask, $settings['mask']);
        $coreConfig = ['default' => $config['default'], 'profiles' => $config['profiles']];
        $registry = Registry::fromArray($coreConfig);
        self::assertSame($maximum, $registry->describe('tickets')['max_id']);
        self::assertSame($expected, $registry->profile('tickets')->encode(42));
        $cached = $this->directory.'/configuration-snapshot.php';
        file_put_contents($cached, '<?php return '.var_export($coreConfig, true).';');
        $restored = Registry::fromArray(require $cached)->profile('tickets');
        foreach ([1, 42, $maximum] as $id) {
            $code = $registry->profile('tickets')->encode($id);
            self::assertMatchesRegularExpression('/\A[A-Z]{'.$letters.'} [0-9]{'.$digits.'}\z/', $code);
            self::assertSame($id, $restored->decode($code));
            self::assertSame($code, $restored->encode($id));
        }
        $snapshot = file_get_contents($file);
        file_put_contents($this->app->environmentFilePath(), "FEISTEL_LETTER_COUNT=1\nFEISTEL_DIGIT_COUNT=invalid");
        self::assertSame(0, $this->install());
        self::assertSame(['installed' => false, 'preserved' => true], $this->jsonOutput());
        self::assertSame($snapshot, file_get_contents($file));
        self::assertSame($maximum, Registry::fromArray($coreConfig)->describe('tickets')['max_id']);
    }

    public function testWidthOverridesUseTheSameProcessPrecedenceAndExplicitSmallMask(): void
    {
        file_put_contents($this->app->environmentFilePath(), "FEISTEL_LETTER_COUNT=3\nFEISTEL_DIGIT_COUNT=7\nFEISTEL_MASK=0x3\n");
        putenv('FEISTEL_LETTER_COUNT=2');
        $_SERVER['FEISTEL_DIGIT_COUNT'] = '6';
        $_ENV['FEISTEL_DIGIT_COUNT'] = '7';
        self::assertSame(0, $this->install());
        $config = require config_path('id-obfuscator.php');
        $options = $config['profiles']['tickets']['versions'][1];
        self::assertSame(2, $options['letter_count']);
        self::assertSame(6, $options['digit_count']);
        self::assertSame(3, $options['mask']);
        self::assertSame(15, Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']])->describe('tickets')['max_id']);
    }

    public function testNumericModeRetainsItsDefaultMaskAndWidth(): void
    {
        file_put_contents($this->app->environmentFilePath(), "FEISTEL_MODE=false\nFEISTEL_LETTER_COUNT=2\nFEISTEL_DIGIT_COUNT=6\n");
        self::assertSame(0, $this->install());
        $config = require config_path('id-obfuscator.php');
        self::assertSame(0x3FFFF, $config['profiles']['tickets']['versions'][1]['mask']);
        self::assertSame('20433146072', Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']])->profile('tickets')->encode(42));
    }

    public static function environmentSources(): iterable
    {
        yield 'process' => ['process'];
        yield 'server' => ['server'];
        yield 'env' => ['env'];
    }

    #[DataProvider('environmentSources')]
    public function testInterpolationUsesExternalOverridesWithAndWithoutConfigurationCache(string $source): void
    {
        match ($source) {
            'process' => putenv('OBFUSCATOR_SIMPLE=13'),
            'server' => $_SERVER['OBFUSCATOR_SIMPLE'] = '13',
            'env' => $_ENV['OBFUSCATOR_SIMPLE'] = '13',
        };
        file_put_contents($this->app->environmentFilePath(), 'OBFUSCATOR_SIMPLE=47'."\n".'OBFUSCATOR_ADD=${OBFUSCATOR_SIMPLE}'."\n");
        $cache = $this->directory.'/cached-config.php';
        $_ENV['APP_CONFIG_CACHE'] = $cache;
        $_SERVER['APP_CONFIG_CACHE'] = $cache;
        putenv('APP_CONFIG_CACHE='.$cache);
        file_put_contents($cache, "<?php return [];\n");
        $this->app->forgetInstance('config_loaded_from_cache');
        self::assertTrue($this->app->configurationIsCached());
        $before = $this->environmentDigest();
        self::assertSame(0, $this->install());
        self::assertSame($before, $this->environmentDigest());
        $cached = require config_path('id-obfuscator.php');
        self::assertSame(13, $cached['profiles']['public']['versions'][1]['multiplier']);
        self::assertSame(13, $cached['profiles']['public']['versions'][1]['offset']);

        unlink(config_path('id-obfuscator.php'));
        unlink($cache);
        $this->app->forgetInstance('config_loaded_from_cache');
        self::assertFalse($this->app->configurationIsCached());
        Dotenv::createUnsafeImmutable($this->app->environmentPath(), $this->app->environmentFile())->load();
        $before = $this->environmentDigest();
        self::assertSame(0, $this->install());
        self::assertSame($before, $this->environmentDigest());
        self::assertSame($cached, require config_path('id-obfuscator.php'));
    }

    public function testMissingEnvironmentFileFailsWithoutWritingConfiguration(): void
    {
        self::assertSame(1, $this->install());
        self::assertSame(1, $this->jsonOutput()['status']);
        self::assertFileDoesNotExist(config_path('id-obfuscator.php'));
    }

    public static function malformedEnvironment(): iterable
    {
        foreach ([
            'OBFUSCATOR_CHARS="private-invalid-#-alphabet"',
            'OBFUSCATOR_CHARS="aa"', 'OBFUSCATOR_SIMPLE=0', 'OBFUSCATOR_SIMPLE=047',
            'OBFUSCATOR_SIMPLE=prime', 'OBFUSCATOR_ADD=prime',
            'OBFUSCATOR_ADD=-1', 'OBFUSCATOR_ADD=9223372036854775808',
            'OBFUSCATOR_ADD=1e3', 'FEISTEL_KEY=0xFFFFFFFFFFFFFFFF', 'FEISTEL_MASK=0x7FFFF',
            'FEISTEL_MASK=18', 'FEISTEL_KEY=0', 'FEISTEL_MODE=maybe',
            'FEISTEL_KEY', 'FEISTEL_KEY="unterminated',
            'FEISTEL_LETTER_COUNT=1', 'FEISTEL_LETTER_COUNT=4', 'FEISTEL_LETTER_COUNT=02',
            'FEISTEL_DIGIT_COUNT=5', 'FEISTEL_DIGIT_COUNT=8', 'FEISTEL_DIGIT_COUNT=6.0',
            'FEISTEL_DIGIT_COUNT=0x6', 'FEISTEL_LETTER_COUNT="2; private-invalid-code"',
            "FEISTEL_LETTER_COUNT=2\nFEISTEL_DIGIT_COUNT=6\nFEISTEL_MASK=0xFFFF",
            "FEISTEL_LETTER_COUNT=2\nFEISTEL_DIGIT_COUNT=7\nFEISTEL_MASK=0x1FFFF",
            "FEISTEL_LETTER_COUNT=3\nFEISTEL_DIGIT_COUNT=6\nFEISTEL_MASK=0x3FFFF",
            "FEISTEL_MODE=false\nFEISTEL_LETTER_COUNT=1",
        ] as $value) {
            yield [$value];
        }
    }

    #[DataProvider('malformedEnvironment')]
    public function testInvalidEnvironmentCannotLeavePartialFilesOrExposeValues(string $content): void
    {
        file_put_contents($this->app->environmentFilePath(), $content);
        self::assertSame(1, $this->install());
        self::assertSame(1, $this->jsonOutput()['status']);
        self::assertFileDoesNotExist(config_path('id-obfuscator.php'));
        self::assertSame([], glob($this->directory.'/config/.id-obfuscator-*'));
        self::assertSame($content, file_get_contents($this->app->environmentFilePath()));
        self::assertStringNotContainsString('private-invalid', Artisan::output());
    }

    public function testStandaloneCompactDefaultsDoNotReadTheEnvironment(): void
    {
        putenv('OBFUSCATOR_SIMPLE=13');
        file_put_contents($this->app->environmentFilePath(), "OBFUSCATOR_ADD=2388\nFEISTEL_KEY=invalid");
        self::assertSame(0, Artisan::call('obfuscator:install', ['--short-url' => true]));
        $config = require config_path('id-obfuscator.php');
        self::assertSame(['public'], array_keys($config['profiles']));
        unset($config['models']);
        self::assertSame('E09', Registry::fromArray($config)->profile()->encode(42));
    }

    public function testCachedCustomApplicationPathWithSuffixIsUsedExactlyOnce(): void
    {
        $cache = $this->directory . '/cached-config.php';
        file_put_contents($cache, "<?php return [];\n");
        $_ENV['APP_CONFIG_CACHE'] = $_SERVER['APP_CONFIG_CACHE'] = $cache;
        putenv('APP_CONFIG_CACHE=' . $cache);
        $this->app->forgetInstance('config_loaded_from_cache');
        self::assertTrue($this->app->configurationIsCached());
        $this->app->loadEnvironmentFrom('custom.staging');
        file_put_contents($this->directory . '/custom.staging', 'OBFUSCATOR_ADD=2388');
        file_put_contents($this->directory . '/custom.staging.staging', 'OBFUSCATOR_ADD=2341');
        self::assertSame(0, Artisan::call('obfuscator:install', [
            '--from-env' => true, '--env' => 'staging', '--json' => true,
        ]));
        $config = require config_path('id-obfuscator.php');
        self::assertSame(2388, $config['profiles']['public']['versions'][1]['offset']);
    }

    public static function explicitProfiles(): iterable
    {
        yield ['0123456789abcdefghijklmnopqrstuvwxyz', 53, 2371, 'p8b'];
        yield ['abcXYZ019_-', 12, 0, '_-X'];
        yield ['01', 1, 0, null];
        yield ['012345', 12, 0, null];
        yield ['CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i', 43, 2341, null];
    }

    #[DataProvider('explicitProfiles')]
    public function testManualInstallationIgnoresEnvironment(
        string $alphabet,
        int $multiplier,
        int $offset,
        ?string $example,
    ): void {
        putenv('OBFUSCATOR_CHARS=invalid');
        putenv('FEISTEL_KEY=invalid');
        self::assertSame(0, Artisan::call('obfuscator:install', [
            '--short-url' => true, '--alphabet' => $alphabet,
            '--multiplier' => (string) $multiplier, '--offset' => (string) $offset, '--json' => true,
        ]));
        self::assertSame(['installed' => true, 'preserved' => false], $this->jsonOutput());
        $config = require config_path('id-obfuscator.php');
        self::assertSame([
            'default' => 'public',
            'profiles' => ['public' => ['current' => 1, 'versions' => [1 => [
                'driver' => 'short-url', 'alphabet' => $alphabet, 'multiplier' => $multiplier, 'offset' => $offset,
            ]]]],
            'models' => [],
        ], $config);
        unset($config['models']);
        $registry = Registry::fromArray($config);
        $codec = $registry->profile();
        foreach ([1, 42, $registry->describe()['max_id']] as $id) {
            self::assertSame($id, $codec->decode($codec->encode($id)));
        }
        if ($example !== null) {
            self::assertSame($example, $codec->encode(42));
            self::assertSame(42, $codec->decode($example));
        }
    }

    public function testPartialOverridesOnlyValidateSelectedValues(): void
    {
        $content = "OBFUSCATOR_CHARS=abcXYZ019_-\nOBFUSCATOR_SIMPLE=047\nOBFUSCATOR_ADD=prime\nFEISTEL_MODE=false";
        file_put_contents($this->app->environmentFilePath(), $content);
        putenv('OBFUSCATOR_SIMPLE=12');
        putenv('OBFUSCATOR_ADD=invalid');
        $before = $this->environmentDigest();
        self::assertSame(0, Artisan::call('obfuscator:install', [
            '--from-env' => true, '--offset' => '0', '--json' => true,
        ]));
        $config = require config_path('id-obfuscator.php');
        self::assertFalse($config['profiles']['tickets']['versions'][1]['letters']);
        unset($config['models']);
        self::assertSame('_-X', Registry::fromArray($config)->profile()->encode(42));
        self::assertSame($before, $this->environmentDigest());
        self::assertSame($content, file_get_contents($this->app->environmentFilePath()));
    }

    public static function generatedProfiles(): iterable
    {
        yield ['01', true, false];
        yield ['abcXYZ019_-', false, true];
        yield ['0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz_-', true, true];
        yield [null, true, true];
    }

    #[DataProvider('generatedProfiles')]
    public function testGeneratedConfigurationIsLiteralAndStable(?string $alphabet, bool $multiply, bool $add): void
    {
        $args = ['--short-url' => true, '--shuffle-alphabet' => true, '--json' => true];
        if ($alphabet !== null) {
            $args['--alphabet'] = $alphabet;
        }
        if ($multiply) {
            $args['--multiplier'] = 'prime';
        }
        if ($add) {
            $args['--offset'] = 'prime';
        }
        self::assertSame(0, Artisan::call('obfuscator:install', $args));
        $file = config_path('id-obfuscator.php');
        $snapshot = file_get_contents($file);
        self::assertDoesNotMatchRegularExpression('/prime|random_int|env\(/', $snapshot);
        $config = require $file;
        $settings = $config['profiles']['public']['versions'][1];
        $expected = $alphabet ?? 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i';
        self::assertEqualsCanonicalizing(str_split($expected), str_split($settings['alphabet']));
        self::assertSame(strlen($expected), count(array_unique(str_split($settings['alphabet']))));
        $multipliers = $multiply ? CompactGenerator::multipliers(strlen($expected)) : [47];
        self::assertTrue(in_array($settings['multiplier'], $multipliers, true));
        self::assertTrue(in_array($settings['offset'], $add ? CompactGenerator::offsets() : [2341], true));
        unset($config['models']);
        self::assertGreaterThanOrEqual(196241958230952626, Registry::fromArray($config)->describe()['max_id']);
        self::assertSame(0, Artisan::call('obfuscator:install', $args));
        self::assertSame(['installed' => false, 'preserved' => true], $this->jsonOutput());
        self::assertSame($snapshot, file_get_contents($file));
    }

    public static function invalidOptions(): iterable
    {
        foreach (['--alphabet', '--multiplier', '--offset', '--shuffle-alphabet'] as $option) {
            yield [[$option => $option === '--shuffle-alphabet' ? true : '12']];
        }
        yield [['--short-url' => true, '--from-env' => true]];
        foreach (['', '0', 'abA0a', 'abc+', 'аб', 'abcdef!'] as $alphabet) {
            yield [['--short-url' => true, '--alphabet' => $alphabet]];
        }
        yield [['--short-url' => true, '--multiplier' => '0']];
        yield [['--short-url' => true, '--multiplier' => '2', '--offset' => (string) (PHP_INT_MAX - 1)]];
        foreach (['', '-1', '+1', '047', '1e3', 'Prime', '12 ', '9223372036854775808'] as $number) {
            foreach (['--offset', '--multiplier'] as $option) {
                yield [['--short-url' => true, $option => $number]];
            }
        }
    }

    #[DataProvider('invalidOptions')]
    public function testInvalidOptionsCannotPublish(array $args): void
    {
        self::assertSame(2, Artisan::call('obfuscator:install', $args + ['--json' => true]));
        self::assertSame(2, $this->jsonOutput()['status']);
        self::assertSame(['.', '..'], scandir($this->directory . '/config'));
    }

    public function testOverridesStillRequireValidEnvironmentAndTickets(): void
    {
        foreach (['FEISTEL_KEY=0', 'OBFUSCATOR_SIMPLE=prime', 'OBFUSCATOR_ADD="unterminated'] as $content) {
            file_put_contents($this->app->environmentFilePath(), $content);
            self::assertSame(1, Artisan::call('obfuscator:install', [
                '--from-env' => true, '--offset' => 'prime', '--json' => true,
            ]));
            self::assertSame(1, $this->jsonOutput()['status']);
            self::assertFileDoesNotExist(config_path('id-obfuscator.php'));
        }
    }

    private function install(): int
    {
        return Artisan::call('obfuscator:install', ['--from-env' => true, '--json' => true]);
    }

    private function environmentDigest(): string
    {
        $values = [];
        foreach ([...self::KEYS, 'UNRELATED_PRIVATE_VALUE'] as $key) {
            $values[$key] = [getenv($key), array_key_exists($key, $_SERVER), $_SERVER[$key] ?? null,
                array_key_exists($key, $_ENV), $_ENV[$key] ?? null];
        }

        return hash('sha256', serialize($values));
    }

    private function jsonOutput(): array
    {
        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
