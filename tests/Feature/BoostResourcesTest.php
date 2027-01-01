<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Orchestra\Testbench\TestCase;
use Symfony\Component\Yaml\Yaml;

final class BoostResourcesTest extends TestCase
{
    private const RESOURCES = __DIR__ . '/../../resources/boost';
    private const SKILL = 'p5ych0-laravel-id-obfuscator';

    public function testGuidelinesRenderWithBladeWithoutInstallingBoost(): void
    {
        $guidelines = view()->file(self::RESOURCES . '/guidelines/core.blade.php')->render();

        self::assertStringContainsString('$order->toPublicId()', $guidelines);
        self::assertStringContainsString(self::SKILL, $guidelines);
    }

    public function testSkillMetadataMatchesItsDirectoryAndIncludesInstructions(): void
    {
        $skill = file_get_contents(self::RESOURCES . '/skills/' . self::SKILL . '/SKILL.md');
        self::assertIsString($skill);
        $sections = preg_split('/^---\h*\r?$/m', $skill, 3);
        self::assertCount(3, $sections);
        self::assertSame('', $sections[0]);

        $metadata = Yaml::parse($sections[1]);
        self::assertSame(self::SKILL, $metadata['name']);
        self::assertIsString($metadata['description']);
        self::assertNotSame('', trim($metadata['description']));
        self::assertNotSame('', trim($sections[2]));
    }
}
