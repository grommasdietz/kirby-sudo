<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use Kirby\Cms\User;

/**
 * Kirby's own Panel views, dialogs, drawers, dropdowns and searches of the
 * playground, through Kirby's Panel router with the plugin's hooks. Kirby
 * marks the view props `@unstable`, so these tests check that the guard
 * still finds every value in what Kirby sends.
 */
final class PanelRoutesTest extends SudoTestCase
{
    public function testAFieldLosesItsValueInKirbysOwnView(): void
    {
        $this->request('panel/site');
        $user = $this->signIn();

        $view = $this->panel('site')['view'];
        $field = $view['props']['tab']['columns'][0]['fields']['apikey'];

        self::assertSame('k-site-view', $view['component']);
        self::assertTrue($view['props']['sudo']);
        self::assertSame('sudo', $field['type']);
        self::assertFalse($field['saveable']);
        self::assertArrayNotHasKey('apikey', $view['props']['versions']['latest']);
        self::assertArrayNotHasKey('apikey', $view['props']['versions']['changes']);
        self::assertSame('Public notes', $view['props']['versions']['latest']['notes']);
        // Kirby's default buttons get the view button first. The Panel shows Unlock.
        self::assertSame('k-sudo-view-button', $view['props']['buttons'][0]['component']);
        self::assertArrayNotHasKey('action', $view['props']['buttons'][0]['props']);
        // Sudo mode alone unlocks the view, which has no strict scope.
        self::assertArrayNotHasKey('sudoScopes', $view['props']);
        self::assertStringNotContainsString('playground-api-key-4711', json_encode($view, JSON_THROW_ON_ERROR));

        $this->unlock($user);
        $view = $this->panel('site')['view'];

        self::assertSame('text', $view['props']['tab']['columns'][0]['fields']['apikey']['type']);
        self::assertSame('playground-api-key-4711', $view['props']['versions']['latest']['apikey']);
        // The same button offers Lock once the view is open.
        self::assertSame('k-sudo-view-button', $view['props']['buttons'][0]['component']);
        self::assertTrue($view['props']['sudo']);
    }

    public function testACustomButtonsOptionPlacesTheButtonItself(): void
    {
        $this->boot(props: [
            'path' => 'panel/site',
            'options' => ['panel' => ['viewButtons' => ['site' => ['preview']]]],
            'request' => ['query' => ['_json' => '1']],
        ]);
        $this->signIn();

        $view = $this->panel('site')['view'];

        self::assertSame('sudo', $view['props']['tab']['columns'][0]['fields']['apikey']['type']);
        self::assertNotContains('k-sudo-view-button', array_column($view['props']['buttons'], 'component'));
    }

    public function testACustomMenuPlacesTheMenuButtonItself(): void
    {
        $this->boot(props: [
            'path' => 'panel/site',
            'options' => ['panel' => ['menu' => fn () => ['site', 'sudo' => Sudo::menuButton(), '-', 'system']]],
            'request' => ['query' => ['_json' => '1']],
        ]);
        $this->signIn();

        $menu = $this->panel('site')['menu'];

        // The fixed key tells the Panel not to add the button above Log out again.
        self::assertSame(['component' => 'k-sudo-menu-button', 'key' => 'sudo', 'props' => []], $menu[1]);
        self::assertCount(1, array_filter($menu, fn (mixed $item): bool => is_array($item) && ($item['key'] ?? null) === 'sudo'));
    }

    public function testAPanelMenuEntryProtectsItsArea(): void
    {
        $this->boot(props: [
            'path' => 'panel/site',
            'options' => ['panel' => ['menu' => ['site' => ['label' => 'Overview', 'sudo' => true], 'users']]],
            'request' => ['query' => ['_json' => '1']],
        ]);
        $user = $this->signIn();

        $panel = $this->panel('site');
        self::assertSame('k-sudo-view', $panel['view']['component']);
        // Kirby passes the entry on to the menu item and ignores the key.
        self::assertSame('Overview', $panel['menu'][0]['props']['text']);
        self::assertSame('k-users-view', $this->panel('users')['view']['component']);

        $this->unlock($user);
        self::assertSame('k-site-view', $this->panel('site')['view']['component']);
    }

    public function testProtectedModelsShowALockedViewWithTheirTitle(): void
    {
        $this->request('panel/pages/vault');
        $user = $this->signIn();
        $client = $this->client();

        $views = [
            'pages/vault' => ['Vault', 'k-page-view', 'vault-code-0815'],
            // Files of a protected page are protected as well.
            'pages/vault/files/codes.csv' => ['codes.csv', 'k-file-view', 'c0d3spl4ygr0und1'],
            // A file protected by its own blueprint, on an ordinary page.
            'pages/about/files/passport.csv' => ['passport.csv', 'k-file-view', 'p4ssp0rtpl4ygr01'],
            // Every account with a protected role.
            'users/' . $client->id() => ['client@example.invalid', 'k-user-view', 'client-notes-0042'],
        ];

        foreach ($views as $path => [$title, $component, $secret]) {
            $view = $this->panel($path)['view'];

            self::assertSame('k-sudo-view', $view['component'], $path);
            self::assertSame($title, $view['title'], $path);
            self::assertFalse($view['props']['strict'], $path);
            self::assertArrayNotHasKey('versions', $view['props'], $path);
            self::assertStringNotContainsString($secret, json_encode($view, JSON_THROW_ON_ERROR), $path);
        }

        $this->unlock($user);

        foreach ($views as $path => [, $component, $secret]) {
            $view = $this->panel($path)['view'];

            self::assertSame($component, $view['component'], $path);
            self::assertStringContainsString($secret, json_encode($view, JSON_THROW_ON_ERROR), $path);
        }
    }

    public function testAStrictPageAndItsFilesNeedTheirOwnUnlock(): void
    {
        // The Panel names the view of the tab that asks, here the contract itself.
        $this->request('panel/pages/contract', query: ['_referrer' => 'pages/contract']);
        $user = $this->signIn();
        $sudo = $this->unlock($user);

        foreach (['pages/contract', 'pages/contract/files/terms.csv'] as $path) {
            $view = $this->panel($path)['view'];

            self::assertSame('k-sudo-view', $view['component'], $path);
            // Sudo mode is on, only the strict unlock is missing.
            self::assertTrue($view['props']['strict'], $path);
        }

        $sudo->unlock('password', self::PASSWORD, ['page:contract']);

        $view = $this->panel('pages/contract')['view'];
        self::assertSame('k-page-view', $view['component']);
        self::assertSame('contract-terms-2026', $view['props']['versions']['latest']['terms']);

        // A file of the contract belongs to its scope.
        self::assertSame('k-file-view', $this->panel('pages/contract/files/terms.csv')['view']['component']);
        self::assertTrue($sudo->allows(['page:contract']));
    }

    public function testAStrictFieldStaysLockedInSudoMode(): void
    {
        $this->request('panel/pages/ledger', query: ['_referrer' => 'pages/ledger']);
        $sudo = $this->unlock($this->signIn());

        $view = $this->panel('pages/ledger')['view'];
        $balance = $view['props']['tab']['columns'][0]['fields']['balance'];

        self::assertSame('sudo', $balance['type']);
        self::assertTrue($balance['strict']);
        self::assertTrue($balance['strictField']);
        self::assertArrayNotHasKey('balance', $view['props']['versions']['latest']);
        self::assertSame('Public ledger notes', $view['props']['versions']['latest']['notes']);

        $sudo->unlock('password', self::PASSWORD, ['page:ledger']);

        $view = $this->panel('pages/ledger')['view'];
        self::assertSame('ledger-balance-4711', $view['props']['versions']['latest']['balance']);
    }

    public function testKirbysOwnAreasCanBeLockedAsAWhole(): void
    {
        $this->request('panel/users', ['areas' => ['users', 'site']]);
        $user = $this->signIn();

        // Protecting `site` locks every page.
        foreach (['users', 'users/' . $user->id(), 'site', 'pages/about'] as $path) {
            self::assertSame('k-sudo-view', $this->panel($path)['view']['component'], $path);
        }

        $this->unlock($user);

        $users = $this->panel('users')['view'];
        self::assertSame('k-users-view', $users['component']);
        // Kirby's own area views get the view button among their default buttons too.
        self::assertSame('k-sudo-view-button', $users['props']['buttons'][0]['component']);
        self::assertSame(1, array_count_values(array_column($users['props']['buttons'], 'component'))['k-sudo-view-button']);

        $about = $this->panel('pages/about')['view'];
        self::assertSame('k-page-view', $about['component']);
        self::assertSame('k-sudo-view-button', $about['props']['buttons'][0]['component']);
    }

    public function testAnUnprotectedViewKeepsKirbysButtons(): void
    {
        $this->request('panel/pages/about');
        $this->signIn();

        $view = $this->panel('pages/about')['view'];

        self::assertArrayNotHasKey('sudo', $view['props']);
        self::assertNotContains('k-sudo-view-button', array_column($view['props']['buttons'], 'component'));
    }

    public function testKirbysOwnDialogsDrawersAndDropdownsOfAProtectedPage(): void
    {
        $this->request('panel/dialogs/pages/vault/changeTitle');
        $user = $this->signIn();

        $dialog = $this->panel('dialogs/pages/vault/changeTitle')['dialog'];
        self::assertSame('k-sudo-dialog', $dialog['component']);
        self::assertSame('pages/vault/changeTitle', explode('?', $dialog['props']['retry']['dialog'])[0]);

        $dropdown = $this->panel('dropdowns/pages/vault')['dropdown'];
        self::assertSame('unlock', $dropdown['options'][0]['icon']);
        self::assertStringStartsWith('sudo?path=', $dropdown['options'][0]['dialog']);

        // Adding a passkey needs sudo mode, also on an unprotected account.
        $drawer = $this->panel('drawers/account/security/method/webauthn')['drawer'];
        self::assertSame('k-sudo-drawer', $drawer['component']);

        $this->unlock($user);

        self::assertSame('k-form-dialog', $this->panel('dialogs/pages/vault/changeTitle')['dialog']['component']);
        self::assertNotSame('k-sudo-drawer', $this->panel('drawers/account/security/method/webauthn')['drawer']['component']);
    }

    public function testTheUnlockDialogNamesThePathItVerifiesFor(): void
    {
        $this->request('panel/dialogs/sudo', query: ['path' => 'pages/contract']);
        $this->signIn();

        $dialog = $this->panel('dialogs/sudo')['dialog'];

        self::assertSame('k-sudo-dialog', $dialog['component']);
        self::assertSame('pages/contract', $dialog['props']['path']);
        self::assertFalse(Sudo::active());
    }

    /** A user whose role blueprint protects the whole account. */
    private function client(): User
    {
        return $this->kirby->impersonate('kirby', fn () => $this->kirby->users()->create([
            'email' => 'client@example.invalid',
            'role' => 'client',
            'content' => ['notes' => 'client-notes-0042'],
        ]));
    }
}
