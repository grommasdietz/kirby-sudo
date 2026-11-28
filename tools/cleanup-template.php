#!/usr/bin/env php
<?php

declare(strict_types=1);

$apply = in_array('--apply', $argv, true);
$root = realpath(__DIR__ . '/..');

if ($root === false) {
    fwrite(STDERR, "Could not resolve project root.\n");
    exit(1);
}

$targets = [
    'tools/init.php' => 'repository personalization script',
    'tools/init-config.json' => 'personalization state',
    'tools/switch-license.php' => 'one-time license switcher',
    'licenses' => 'license source templates',
    'TEMPLATE_SETUP.md' => 'one-time repository creation guide',
    'tools/cleanup-template.php' => 'this cleanup script',
];

function writeRuntimeGitAttributes(string $root): void
{
    $content = <<<'ATTRIBUTES'
# GitHub tag archives and Composer exports contain only runtime plugin files.

# Git / GitHub
.DS_Store export-ignore
.gitattributes export-ignore
.github/ export-ignore
.gitignore export-ignore
__MACOSX/ export-ignore

# Playground (development-only)
playground/ export-ignore

# Dev tooling
.editorconfig export-ignore
.husky/ export-ignore
.markdownlint.json export-ignore
.node-version export-ignore
.php-cs-fixer.cache export-ignore
.php-cs-fixer.dist.php export-ignore
.phpunit.cache/ export-ignore
.prettierignore export-ignore
.releaserc export-ignore
.vscode/ export-ignore
commitlint.config.cjs export-ignore
eslint.config.cjs export-ignore
phpunit.xml.dist export-ignore
playwright.config.ts export-ignore
postcss.config.cjs export-ignore
psalm.xml.dist export-ignore

# Dependency manager metadata (not needed at runtime)
composer.lock export-ignore
node_modules/ export-ignore
package.json export-ignore
.pnpmfile.cjs export-ignore
pnpm-lock.yaml export-ignore
pnpm-workspace.yaml export-ignore
playwright-report/ export-ignore
test-results/ export-ignore
tsconfig.json export-ignore
vendor/ export-ignore
kirby/ export-ignore

# Markdown (development only)
AGENTS.md export-ignore
CONTRIBUTING.md export-ignore
SECURITY.md export-ignore
STYLE_GUIDE.md export-ignore

# Source + tests (runtime artifacts are index.php, compiled index.{js,css}, and PHP in lib/)
dist/ export-ignore
docs/ export-ignore
licenses/ export-ignore
src/ export-ignore
tests/ export-ignore
tools/ export-ignore
ATTRIBUTES;

    if (file_put_contents($root . '/.gitattributes', $content . "\n") === false) {
        throw new RuntimeException('Could not write runtime .gitattributes.');
    }
}

function removePath(string $path): void
{
    if (!file_exists($path) && !is_link($path)) {
        return;
    }

    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        $item->isDir() && !$item->isLink()
            ? rmdir($item->getPathname())
            : unlink($item->getPathname());
    }

    rmdir($path);
}

echo $apply
    ? "Removing template-only files.\n"
    : "Dry run. Re-run with --apply to remove files.\n";

if ($apply) {
    writeRuntimeGitAttributes($root);
    echo "[updated] .gitattributes — runtime-only GitHub tag archive policy\n";
} else {
    echo "[would update] .gitattributes — runtime-only GitHub tag archive policy\n";
}

foreach ($targets as $relative => $reason) {
    $path = $root . '/' . $relative;

    if (!file_exists($path) && !is_link($path)) {
        echo "[skip] {$relative}\n";
        continue;
    }

    if ($apply) {
        removePath($path);
        echo "[removed] {$relative} — {$reason}\n";
    } else {
        echo "[would remove] {$relative} — {$reason}\n";
    }
}

echo "\nBefore the first release:\n";
echo "- Review README.md and docs/usage/ for plugin-specific content.\n";
echo "- Run composer run setup if initialization removed Composer lock files.\n";
echo "- Run pnpm run test:archive; it rejects remaining setup files and placeholder identifiers.\n";
