<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every key that the plugin uses exists, and English has no key that
 * nothing uses. `TranslationContractTest` keeps the other languages in line
 * with English.
 */
final class TranslationUsageTest extends TestCase
{
    /** Keys that the unlock dialog builds from a method name. */
    private const array DYNAMIC = [
        'grommasdietz.sudo.label.code',
        'grommasdietz.sudo.label.email',
        'grommasdietz.sudo.label.password',
        'grommasdietz.sudo.label.totp',
        'grommasdietz.sudo.method.email',
        'grommasdietz.sudo.method.password',
        'grommasdietz.sudo.method.totp',
        'grommasdietz.sudo.method.webauthn',
    ];

    public function testEveryKeyInUseExists(): void
    {
        $english = self::translations('en');

        foreach (self::used() as $key) {
            self::assertArrayHasKey($key, $english, $key . ' is used but not translated');
        }
    }

    public function testEveryKeyIsInUse(): void
    {
        $used = self::used();

        foreach (array_keys(self::translations('en')) as $key) {
            self::assertContains($key, $used, $key . ' is translated but never used');
        }
    }

    /** @return array<string, string> */
    private static function translations(string $language): array
    {
        /** @var array<string, string> */
        return require dirname(__DIR__, 2) . '/translations/' . $language . '.php';
    }

    /**
     * Keys in the Panel code, translated strings and exception keys of the
     * PHP code, which Kirby prefixes with `error.`, and the dynamic keys.
     *
     * @return list<string>
     */
    private static function used(): array
    {
        $root = dirname(__DIR__, 2);
        $keys = self::DYNAMIC;

        foreach (self::files($root . '/src', ['js', 'vue']) as $file) {
            preg_match_all('~["\'](grommasdietz\.sudo\.[A-Za-z0-9.]+[A-Za-z0-9])["\']~', (string) file_get_contents($file), $matches);
            array_push($keys, ...$matches[1]);
        }

        $php = [$root . '/index.php', ...self::files($root . '/lib', ['php']), ...self::files($root . '/config', ['php'])];

        foreach ($php as $file) {
            $source = (string) file_get_contents($file);

            preg_match_all('~(?:I18n::translate\(|\'label\' => )(?:\$\w+ \? )?\'(grommasdietz\.sudo[A-Za-z0-9.]*)\'(?: : \'(grommasdietz\.sudo[A-Za-z0-9.]*)\')?~', $source, $matches);
            array_push($keys, ...array_filter([...$matches[1], ...$matches[2]]));

            preg_match_all('~(?:key: |\$defaultKey = )\'(grommasdietz\.sudo\.[A-Za-z0-9.]+)\'~', $source, $matches);
            array_push($keys, ...array_map(static fn (string $key): string => 'error.' . $key, $matches[1]));
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param list<string> $extensions
     * @return list<string>
     */
    private static function files(string $directory, array $extensions): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if ($file->isFile() && in_array($file->getExtension(), $extensions, true)) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
