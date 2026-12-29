<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15\Tests\Fitness;

use PHPUnit\Framework\TestCase;

/**
 * keycloak-cluster TDD-006 §6, fitness function 1: the middleware requires no framework and no PSR-7
 * implementation, so it works in any PSR-15 stack. composer-dependency-analyser (deps:check) fails on a used
 * package that is not required; this fails on a framework that is required.
 */
final class NoFrameworkDependencyTest extends TestCase
{
    private const string FRAMEWORKS
        = '#^(symfony|illuminate|laravel|yiisoft|laminas|mezzio|slim|cakephp|doctrine|nyholm|guzzlehttp)/#';

    private const string NAMESPACES
        = '#\\b(Symfony|Illuminate|Laravel|Yiisoft|Doctrine|Mezzio|Slim|Laminas|Nyholm|GuzzleHttp)\\\\#';

    public function testComposerJsonRequiresNoFramework(): void
    {
        $composer = json_decode(
            (string) file_get_contents(__DIR__ . '/../../composer.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($composer);
        $require = $composer['require'] ?? null;
        self::assertIsArray($require);

        self::assertSame([], preg_grep(self::FRAMEWORKS, array_keys($require)));
    }

    public function testNoSourceFileImportsAFramework(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src')) as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (preg_match(self::NAMESPACES, $source) === 1) {
                $offenders[] = $file->getFilename();
            }
        }

        self::assertSame([], $offenders);
    }
}
