<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Tests\Integration;

use Closure;
use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Guard\ApiGuard;
use GrommasDietz\Sudo\Guard\PanelGuard;
use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Scope;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use GrommasDietz\Sudo\ViewButton;
use Kirby\Http\Route;
use Kirby\Panel\Ui\View;

/**
 * Strict areas, models and fields need their own unlock, which ends when a
 * view request enters or leaves them. The playground's `ledger` page has a
 * strict `balance` field next to an ordinary `notes` field.
 */
final class StrictTest extends SudoTestCase
{
    public function testAreasModelsAndFieldsCanBeStrict(): void
    {
        $kirby = $this->boot(['areas' => [
            'system',
            'banking' => ['strict' => true],
            'office' => ['mode' => 'area', 'strict' => true],
            'mail' => 'values',
        ]], [
            'areas' => [
                'banking' => fn () => ['label' => 'Banking', 'sudo' => 'values'],
                'mail' => fn () => ['label' => 'Mail', 'sudo' => ['mode' => 'values', 'strict' => true]],
                'notes' => fn () => ['label' => 'Notes', 'sudo' => ['mode' => 'values', 'strict' => true]],
            ],
        ]);
        $protection = Protection::for($kirby);
        // Kirby only finds pages for a signed-in user.
        $this->signIn();

        // An array without a mode keeps the area's own mode.
        self::assertSame(Protection::VALUES, $protection->mode('banking'));
        self::assertTrue($protection->strict('banking'));
        self::assertSame(Protection::AREA, $protection->mode('office'));
        self::assertTrue($protection->strict('office'));
        // A string from the site replaces the area's own default as a whole.
        self::assertSame(Protection::VALUES, $protection->mode('mail'));
        self::assertFalse($protection->strict('mail'));
        self::assertTrue($protection->strict('notes'));
        self::assertFalse($protection->strict('system'));

        $ledger = $kirby->page('ledger');
        self::assertSame(['balance'], $protection->fields($ledger));
        self::assertSame(['balance'], $protection->strictFields($ledger));
        self::assertNull($protection->strictModel($ledger));
        self::assertSame('page:ledger', $protection->scope($ledger));
        self::assertNull($protection->scope($kirby->page('vault')));
        self::assertSame(['page:ledger'], $protection->required(Protection::target('pages/ledger/fields/balance')));
        self::assertSame([], $protection->required(Protection::target('pages/ledger/fields/notes')));
        self::assertSame(['area:banking'], $protection->scopes('banking', null));
    }

    public function testStrictUnlocksAddUpAndEndWithSudoMode(): void
    {
        $this->boot();
        $user = $this->signIn();
        $sudo = Sudo::for($user);

        $sudo->unlock('password', self::PASSWORD, ['area:banking']);
        self::assertSame(['area:banking'], $sudo->scopes());
        self::assertTrue($sudo->allows(['area:banking']));
        self::assertFalse($sudo->allows(['page:ledger']));

        // Another verification keeps the scopes of other tabs.
        $sudo->unlock('password', self::PASSWORD, ['page:ledger']);
        self::assertSame(['area:banking', 'page:ledger'], $sudo->scopes());
        self::assertSame(['area:banking', 'page:ledger'], $sudo->state()['scopes']);

        $sudo->forget(['area:banking']);
        self::assertSame(['page:ledger'], $sudo->scopes());
        self::assertTrue($sudo->unlocked());

        $sudo->lock();
        self::assertSame([], $sudo->scopes());

        // A new grant starts without the scopes of an ended one.
        $sudo->unlock('password', self::PASSWORD);
        self::assertSame([], $sudo->scopes());
    }

    public function testAStrictAreaNeedsItsOwnUnlock(): void
    {
        $this->boot(['areas' => ['banking' => ['mode' => 'values', 'strict' => true]]]);
        $user = $this->signIn();

        $this->unlock($user);
        self::assertSame('area:banking', Sudo::scope('banking'));
        self::assertNull(Sudo::scope('system'));
        self::assertFalse(Sudo::active('banking'));
        self::assertTrue(Sudo::active('system'));

        try {
            Sudo::ensure('banking');
            self::fail('Sudo mode alone must not pass the checks of a strict area.');
        } catch (SudoRequiredException) {
            $this->addToAssertionCount(1);
        }

        Sudo::for($user)->unlock('password', self::PASSWORD, [Scope::area('banking')]);
        self::assertTrue(Sudo::active('banking'));
        Sudo::ensure('banking');
    }

    public function testAStrictFieldStaysLockedInSudoModeUntilItsPageIsUnlocked(): void
    {
        // The Panel reloads the view it unlocked, which names itself as the referrer.
        $this->boot(props: ['request' => ['query' => ['_referrer' => 'pages/ledger']]]);
        $user = $this->signIn();
        $this->unlock($user);

        $view = $this->call(PanelGuard::route($this->ledgerRoute(), 'pages/ledger', 'GET'));

        self::assertTrue($view->attrs['sudo']);
        self::assertArrayNotHasKey('balance', (array) $view->attrs['versions']['latest']);
        self::assertSame('Public ledger notes', $view->attrs['versions']['latest']->notes);
        self::assertSame('sudo', $view->attrs['tab']['columns'][0]['fields']['balance']['type']);
        self::assertTrue($view->attrs['tab']['columns'][0]['fields']['balance']['strict']);
        self::assertStringNotContainsString('ledger-balance-4711', json_encode($view->render(), JSON_THROW_ON_ERROR));

        Sudo::for($user)->unlock('password', self::PASSWORD, ['page:ledger']);
        $view = $this->call(PanelGuard::route($this->ledgerRoute(), 'pages/ledger', 'GET'));

        self::assertSame('ledger-balance-4711', $view->attrs['versions']['latest']->balance);
        self::assertSame('text', $view->attrs['tab']['columns'][0]['fields']['balance']['type']);
    }

    public function testViewRequestsThatEnterOrLeaveAScopeEndItsUnlock(): void
    {
        // [referrer, requested view, whether the unlock of the ledger stays]
        $cases = [
            'reload of the view' => ['pages/ledger', 'pages/ledger', true],
            'leaving the view' => ['pages/ledger', 'pages/about', false],
            'entering the view' => ['pages/about', 'pages/ledger', false],
            'browser reload or new tab' => [null, 'pages/ledger', false],
            'another tab elsewhere' => ['site', 'pages/about', true],
        ];

        foreach ($cases as $case => [$referrer, $path, $kept]) {
            $query = $referrer !== null ? ['_referrer' => $referrer] : [];
            $this->boot(props: ['request' => ['query' => $query]]);
            $user = $this->signIn();
            $sudo = Sudo::for($user);
            $sudo->unlock('password', self::PASSWORD, ['page:ledger']);

            PanelGuard::route(
                $this->route('pages/(:any)', fn () => new View(component: 'k-page-view'), ['area' => 'site']),
                $path,
                'GET',
            );

            self::assertSame($kept, $sudo->allows(['page:ledger']), $case);
            self::assertTrue($sudo->unlocked(), $case);
        }
    }

    public function testDialogsDoNotEndAStrictUnlock(): void
    {
        $this->boot(props: ['request' => ['query' => ['_referrer' => 'pages/about']]]);
        $sudo = $this->unlock($this->signIn());
        Sudo::for($sudo->user())->unlock('password', self::PASSWORD, ['page:ledger']);

        PanelGuard::route(
            $this->route('dialogs/pages/(:any)/changeTitle', fn () => [], ['area' => 'site', 'type' => 'dialog']),
            'dialogs/pages/about/changeTitle',
            'GET',
        );

        self::assertTrue($sudo->allows(['page:ledger']));
    }

    public function testValuesModeKeepsViewsOpenAndGuardsTheRest(): void
    {
        $this->boot(['areas' => ['reports' => 'values']]);
        $this->signIn();

        $view = $this->route('reports', fn () => new View(component: 'k-reports-view'), ['area' => 'reports']);
        $result = $this->call(PanelGuard::route($view, 'reports', 'GET'));
        self::assertSame('k-reports-view', $result->component);
        self::assertTrue($result->attrs['sudo']);

        // The Panel reloads the view when sudo mode starts or ends.
        $view = $this->route('reports', fn () => ['component' => 'k-reports-view', 'props' => ['sudoLocked' => true]], ['area' => 'reports']);
        $result = $this->call(PanelGuard::route($view, 'reports', 'GET'));
        self::assertSame(['sudoLocked' => true, 'sudo' => true], $result['props']);

        $dialog = $this->call(PanelGuard::route(
            $this->route('dialogs/reports/export', fn () => ['component' => 'k-export-dialog'], ['area' => 'reports', 'type' => 'dialog']),
            'dialogs/reports/export',
            'GET',
        ));
        self::assertSame(['component' => 'k-sudo-dialog', 'props' => ['retry' => ['dialog' => 'reports/export']]], $dialog);

        $search = $this->call(PanelGuard::route(
            $this->route('search/reports', fn () => ['TEST-result'], ['area' => 'reports', 'type' => 'search']),
            'search/reports',
            'GET',
        ));
        self::assertSame([], $search);
    }

    public function testAStrictAreaLocksItsDialogsInSudoModeToo(): void
    {
        $this->boot(['areas' => ['reports' => ['mode' => 'area', 'strict' => true]]]);
        $user = $this->unlock($this->signIn())->user();

        $dialog = $this->call(PanelGuard::route(
            $this->route('dialogs/reports/export', fn () => ['component' => 'k-export-dialog'], ['area' => 'reports', 'type' => 'dialog']),
            'dialogs/reports/export',
            'GET',
        ));
        self::assertSame('k-sudo-dialog', $dialog['component']);
        self::assertTrue($dialog['props']['strict']);

        Sudo::for($user)->unlock('password', self::PASSWORD, ['area:reports']);
        $dialog = $this->call(PanelGuard::route(
            $this->route('dialogs/reports/export', fn () => ['component' => 'k-export-dialog'], ['area' => 'reports', 'type' => 'dialog']),
            'dialogs/reports/export',
            'GET',
        ));
        self::assertSame('k-export-dialog', $dialog['component']);
    }

    public function testSavingAStrictFieldNeedsItsPageUnlocked(): void
    {
        $kirby = $this->boot(props: [
            'path' => 'api/pages/ledger/changes/save',
            'request' => ['method' => 'POST', 'body' => ['balance' => 'TEST-attacker']],
        ]);
        $user = $this->signIn();
        $this->unlock($user);
        $api = $kirby->api()->clone(['requestMethod' => 'POST']);

        try {
            ApiGuard::check($api);
            self::fail('Sudo mode alone must not save a strict field.');
        } catch (SudoRequiredException) {
            $this->addToAssertionCount(1);
        }

        Sudo::for($user)->unlock('password', self::PASSWORD, ['page:ledger']);
        ApiGuard::check($api);
        $this->addToAssertionCount(1);
    }

    public function testUpdatingAStrictFieldNeedsItsPageUnlocked(): void
    {
        $kirby = $this->boot();
        $user = $this->signIn();
        $this->unlock($user);

        // Other fields of the page stay editable in sudo mode.
        $kirby->page('ledger')->update(['notes' => 'TEST-notes']);

        try {
            $kirby->page('ledger')->update(['balance' => 'TEST-attacker']);
            self::fail('Sudo mode alone must not change a strict field.');
        } catch (SudoRequiredException) {
            $this->addToAssertionCount(1);
        }

        Sudo::for($user)->unlock('password', self::PASSWORD, ['page:ledger']);
        $page = $kirby->page('ledger')->update(['balance' => 'TEST-balance']);
        self::assertSame('TEST-balance', $page->balance()->value());
    }

    public function testUnlockRoutesVerifyForTheScopesOfAPath(): void
    {
        $this->boot(props: ['request' => ['method' => 'POST', 'body' => [
            'method' => 'password',
            'input' => self::PASSWORD,
            'path' => 'pages/ledger',
        ]]]);
        $user = $this->signIn();
        $this->unlock($user);
        $routes = $this->apiRoutes();

        // In sudo mode, a path with a strict scope that is not unlocked needs a verification.
        self::assertSame('password', $routes['sudo/challenge']()['challenge']['method']);

        $state = $routes['sudo/unlock']();
        self::assertSame(['page:ledger'], $state['scopes']);
        self::assertArrayNotHasKey('challenge', $routes['sudo/challenge']());
        self::assertTrue($routes['sudo']()['allowed']);
    }

    public function testPluginsBuildTheSamePlaceholderAsKirbysOwnViews(): void
    {
        $this->boot();
        $user = $this->signIn();

        $field = Sudo::placeholder('contacts', ['label' => 'Contacts', 'type' => 'structure', 'width' => '1/2'], strict: true);

        self::assertSame('sudo', $field['type']);
        self::assertSame('Contacts', $field['label']);
        self::assertSame('1/2', $field['width']);
        self::assertFalse($field['saveable']);
        self::assertTrue($field['collection']);
        self::assertTrue($field['strictField']);
        // Without sudo mode, more than the strict unlock is missing.
        self::assertArrayNotHasKey('strict', $field);

        $this->unlock($user);
        self::assertTrue(Sudo::placeholder('contacts', ['label' => 'Contacts'], strict: true)['strict']);
    }

    public function testTheViewButtonRendersInEveryPanelSession(): void
    {
        $kirby = $this->boot();

        // Without a Panel session, nothing can be unlocked.
        self::assertNull(ViewButton::for($kirby->page('about')));

        $this->signIn();

        // The Panel decides what it shows from the view and the session.
        self::assertSame(['component' => 'k-sudo-view-button'], ViewButton::for($kirby->page('about')));
        self::assertSame(['component' => 'k-sudo-view-button'], ViewButton::for());
    }

    public function testViewsOfAStrictScopeNameTheirScopes(): void
    {
        $this->boot(['areas' => ['reports' => ['mode' => 'values', 'strict' => true], 'archive' => 'strict']]);
        $this->signIn();

        // A locked area view names the scope of its area.
        $archive = $this->call(PanelGuard::route(
            $this->route('archive', fn () => new View(component: 'k-archive-view'), ['area' => 'archive']),
            'archive',
            'GET',
        ));
        self::assertSame('k-sudo-view', $archive->component);
        self::assertSame(['area:archive'], $archive->attrs['sudoScopes']);

        // In values mode, the plugin's own view does.
        $reports = $this->call(PanelGuard::route(
            $this->route('reports', fn () => ['component' => 'k-reports-view', 'props' => ['sudoLocked' => true]], ['area' => 'reports']),
            'reports',
            'GET',
        ));
        self::assertSame(['sudoLocked' => true, 'sudo' => true, 'sudoScopes' => ['area:reports']], $reports['props']);

        // A view that sudo mode alone unlocks names none.
        $vault = $this->call(PanelGuard::route(
            $this->route('pages/(:any)', fn () => new View(component: 'k-page-view'), ['area' => 'site']),
            'pages/vault',
            'GET',
        ));
        self::assertTrue($vault->attrs['sudo']);
        self::assertArrayNotHasKey('sudoScopes', $vault->attrs);
    }

    public function testAPageWithAStrictFieldNamesItsScopeOnceUnlocked(): void
    {
        // The Panel reloads the view it unlocked, which names itself as the referrer.
        $this->boot(props: ['request' => ['query' => ['_referrer' => 'pages/ledger']]]);
        $user = $this->signIn();
        Sudo::for($user)->unlock('password', self::PASSWORD, ['page:ledger']);

        $view = $this->call(PanelGuard::route($this->ledgerRoute(), 'pages/ledger', 'GET'));

        self::assertSame('ledger-balance-4711', $view->attrs['versions']['latest']->balance);
        self::assertSame(['page:ledger'], $view->attrs['sudoScopes']);
    }

    public function testALockForAPathEndsOnlyItsStrictUnlock(): void
    {
        $this->boot(props: ['request' => ['method' => 'POST', 'body' => ['path' => 'pages/ledger']]]);
        $user = $this->signIn();
        $sudo = Sudo::for($user);
        $sudo->unlock('password', self::PASSWORD, ['page:ledger', 'area:banking']);

        $state = $this->apiRoutes()['sudo/lock']();

        self::assertTrue($state['unlocked']);
        self::assertSame(['area:banking'], $state['scopes']);
        self::assertTrue($sudo->unlocked());
        self::assertFalse($sudo->allows(['page:ledger']));
    }

    public function testALockWithoutAPathEndsSudoMode(): void
    {
        $this->boot(props: ['request' => ['method' => 'POST', 'body' => []]]);
        $user = $this->signIn();
        Sudo::for($user)->unlock('password', self::PASSWORD, ['page:ledger']);

        $state = $this->apiRoutes()['sudo/lock']();

        self::assertFalse($state['unlocked']);
        self::assertSame([], $state['scopes']);
    }

    /** @return array<string, Closure> */
    private function apiRoutes(): array
    {
        $routes = [];

        foreach (require dirname(__DIR__, 2) . '/config/api.php' as $route) {
            $routes[$route['pattern']] = $route['action'];
        }

        return $routes;
    }

    private function ledgerRoute(): Route
    {
        // A new view per call, as the guard changes the view it redacts.
        return $this->route('pages/(:any)', fn () => StrictTest::ledgerView(), ['area' => 'site']);
    }

    public static function ledgerView(): View
    {
        return new View(
            component: 'k-page-view',
            versions: [
                'latest' => (object) ['notes' => 'Public ledger notes', 'balance' => 'ledger-balance-4711'],
            ],
            tab: [
                'name' => 'main',
                'columns' => [[
                    'width' => '1/1',
                    'fields' => [
                        'balance' => ['name' => 'balance', 'type' => 'text', 'label' => 'Balance'],
                        'notes' => ['name' => 'notes', 'type' => 'text', 'label' => 'Notes'],
                    ],
                ]],
            ],
        );
    }

    /** @param array<string, mixed> $attributes */
    private function route(string $pattern, Closure $action, array $attributes = []): Route
    {
        return new Route($pattern, 'GET', $action, [
            'auth' => true,
            'type' => 'view',
            ...$attributes,
        ]);
    }

    private function call(Route $route): mixed
    {
        return $route->action()->call($route, ...$route->arguments());
    }
}
