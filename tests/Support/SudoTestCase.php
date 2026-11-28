<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Tests\Support;

use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\TestCase;
use Kirby\Cms\App;
use Kirby\Cms\User;
use Kirby\Filesystem\Dir;

/**
 * Boots the playground with temporary accounts, sessions and content,
 * so that tests can sign in, unlock and change content without touching
 * the playground fixtures. The playground blueprints protect the `system`
 * area by config, the `vault` page by blueprint and the `apikey` site
 * field and `iban` user field by field. The `balance` field of the
 * `ledger` page needs a strict unlock.
 */
abstract class SudoTestCase extends TestCase
{
    protected const string PASSWORD = 'TEST-sudo-password-2026';

    private string $temporary = '';

    protected function tearDown(): void
    {
        // Remove the session before its file disappears with the temporary roots.
        if (isset($this->kirby)) {
            try {
                $this->kirby->auth()->session()->destroy();
            } catch (\Throwable) {
                // No session was started.
            }
        }

        parent::tearDown();

        if ($this->temporary !== '') {
            Dir::remove($this->temporary);
        }
    }

    /**
     * @param array<string, mixed> $options Plugin and Kirby options.
     * @param array<string, mixed> $props Further App props, such as `path`, `request` or `areas`.
     */
    protected function boot(array $options = [], array $props = []): App
    {
        $this->temporary = sys_get_temp_dir() . '/kirby-sudo-' . bin2hex(random_bytes(6));

        foreach (['accounts', 'sessions', 'cache'] as $directory) {
            Dir::make($this->temporary . '/' . $directory, true);
        }

        Dir::copy(dirname(__DIR__, 2) . '/playground/content', $this->temporary . '/content');

        return $this->bootKirby(array_replace_recursive([
            'roots' => [
                'accounts' => $this->temporary . '/accounts',
                'cache' => $this->temporary . '/cache',
                'content' => $this->temporary . '/content',
                'sessions' => $this->temporary . '/sessions',
            ],
            'options' => [
                'grommasdietz.sudo' => ['areas' => ['system'], ...$options],
            ],
        ], $props));
    }

    /** Creates an admin and signs them in to the current session. */
    protected function signIn(string $email = 'sudo@example.invalid'): User
    {
        $this->kirby->impersonate('kirby');

        $user = $this->kirby->users()->create([
            'email' => $email,
            'role' => 'admin',
            'password' => self::PASSWORD,
            'iban' => 'TEST-IBAN-0000',
        ]);

        $this->kirby->impersonate(null);
        $this->kirby->auth()->setUser($user);

        return $user;
    }

    protected function unlock(User $user): Sudo
    {
        $sudo = Sudo::for($user);
        $sudo->unlock('password', self::PASSWORD);

        return $sudo;
    }
}
