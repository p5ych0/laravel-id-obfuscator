<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\TestCase;
use P5ych0\IdObfuscator\Registry;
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
