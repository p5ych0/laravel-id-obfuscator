<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\TestCase;
use P5ych0\LaravelIdObfuscator\IdObfuscatorServiceProvider;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\InstallFilesystemState;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// Fault functions must be registered before PHP caches native command function calls.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InstallAtomicityTest extends TestCase
{
    private string $temporaryDirectory;
    private string $originalConfigPath;

    protected function getPackageProviders($app): array
    {
        return [IdObfuscatorServiceProvider::class];
    }

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/install-filesystem.php';
        parent::setUp();
        InstallFilesystemState::$shortWrite = false;
        InstallFilesystemState::$linkFailure = false;
        InstallFilesystemState::$concurrentContent = null;
        $this->temporaryDirectory = sys_get_temp_dir().'/p5id-install-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryDirectory);
        $this->originalConfigPath = $this->app->configPath();
        $this->app->useConfigPath($this->temporaryDirectory);
    }

    protected function tearDown(): void
    {
        InstallFilesystemState::$shortWrite = false;
        InstallFilesystemState::$linkFailure = false;
        InstallFilesystemState::$concurrentContent = null;
        $this->app->useConfigPath($this->originalConfigPath);
        foreach (glob($this->temporaryDirectory.'/.id-obfuscator-*') as $temporary) {
            unlink($temporary);
        }
        $path = $this->temporaryDirectory.'/id-obfuscator.php';
        if (file_exists($path) || is_link($path)) {
            unlink($path);
        }
        rmdir($this->temporaryDirectory);
        parent::tearDown();
    }

    public function testFailedWriteLeavesNoConfigurationAndRetrySucceeds(): void
    {
        $path = config_path('id-obfuscator.php');
        InstallFilesystemState::$shortWrite = true;
        self::assertSame(1, Artisan::call('obfuscator:install', ['--json' => true]));
        self::assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['status']);
        self::assertFileDoesNotExist($path);
        self::assertSame([], glob($this->temporaryDirectory.'/.id-obfuscator-*'));

        InstallFilesystemState::$shortWrite = false;
        self::assertSame(0, Artisan::call('obfuscator:install', ['--json' => true]));
        self::assertTrue(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['installed']);
        self::assertSame(file_get_contents(__DIR__.'/../../config/id-obfuscator.php'), file_get_contents($path));
        self::assertSame([], glob($this->temporaryDirectory.'/.id-obfuscator-*'));
    }

    public function testConcurrentConfigurationWinsWithoutBeingOverwritten(): void
    {
        $content = "<?php return ['application' => true];\n";
        InstallFilesystemState::$concurrentContent = $content;
        self::assertSame(0, Artisan::call('obfuscator:install', ['--json' => true]));
        self::assertSame(['installed' => false, 'preserved' => true], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame($content, file_get_contents(config_path('id-obfuscator.php')));
        self::assertSame([], glob($this->temporaryDirectory.'/.id-obfuscator-*'));
    }

    public function testPublicationFailureLeavesNoPartialFileAndCanBeRetried(): void
    {
        InstallFilesystemState::$linkFailure = true;
        self::assertSame(1, Artisan::call('obfuscator:install', ['--json' => true]));
        self::assertFileDoesNotExist(config_path('id-obfuscator.php'));
        self::assertSame([], glob($this->temporaryDirectory.'/.id-obfuscator-*'));

        InstallFilesystemState::$linkFailure = false;
        self::assertSame(0, Artisan::call('obfuscator:install', ['--json' => true]));
        self::assertTrue(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['installed']);
    }

    public function testGeneratorFailureIsSafeAndExistingFilesSkipTheGenerator(): void
    {
        require __DIR__ . '/../Fixtures/failing-random.php';
        $path = config_path('id-obfuscator.php');
        $args = ['--short-url' => true, '--multiplier' => 'prime', '--json' => true];
        self::assertSame(1, Artisan::call('obfuscator:install', $args));
        self::assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['status']);
        self::assertFileDoesNotExist($path);
        self::assertSame([], glob($this->temporaryDirectory . '/.id-obfuscator-*'));
        self::assertSame(0, Artisan::call('obfuscator:install'));
        $original = hash_file('sha256', $path);
        self::assertSame(0, Artisan::call('obfuscator:install', $args));
        self::assertSame(
            ['installed' => false, 'preserved' => true],
            json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR),
        );
        self::assertSame($original, hash_file('sha256', $path));
    }
}
