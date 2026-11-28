<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Tests\Integration;

use Closure;
use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Guard\PanelGuard;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use Kirby\Http\Route;
use Kirby\Panel\Ui\View;

final class PanelGuardTest extends SudoTestCase
{
    public function testUnprotectedRoutesStayUntouched(): void
    {
        $this->boot();
        $this->signIn();
        $route = $this->route('pages/(:any)', fn () => 'about', ['area' => 'site']);

        self::assertSame($route, PanelGuard::route($route, 'pages/about', 'GET'));
    }

    public function testRoutesWithoutAuthOrSessionStayUntouched(): void
    {
        $this->boot();
        $public = $this->route('system', fn () => 'public', ['area' => 'system', 'auth' => false]);
        $guest = $this->route('system', fn () => 'guest', ['area' => 'system']);

        self::assertSame($public, PanelGuard::route($public, 'system', 'GET'));
        self::assertSame($guest, PanelGuard::route($guest, 'system', 'GET'));
    }

    public function testLockedAreaViewNeverRunsTheOriginalAction(): void
    {
        $this->boot();
        $this->signIn();
        $called = false;
        $route = $this->route('system', function () use (&$called) {
            $called = true;

            return new View(component: 'k-system-view');
        }, ['area' => 'system']);

        $result = $this->call(PanelGuard::route($route, 'system', 'GET'));

        self::assertFalse($called);
        self::assertInstanceOf(View::class, $result);
        self::assertSame('k-sudo-view', $result->component);
        self::assertTrue($result->attrs['sudo']);
    }

    public function testLockedModelViewKeepsTitleAndBreadcrumbOnly(): void
    {
        $this->boot();
        $this->signIn();
        $route = $this->route('pages/(:any)', fn () => new View(
            component: 'k-page-view',
            breadcrumb: [['label' => 'Vault', 'link' => 'pages/vault']],
            title: 'Vault',
            versions: ['latest' => ['code' => 'TEST-secret']],
        ), ['area' => 'site']);

        $result = $this->call(PanelGuard::route($route, 'pages/vault', 'GET'));

        self::assertInstanceOf(View::class, $result);
        self::assertSame('k-sudo-view', $result->component);
        self::assertSame('Vault', $result->title);
        self::assertSame([['label' => 'Vault', 'link' => 'pages/vault']], $result->breadcrumb);
        self::assertArrayNotHasKey('versions', $result->attrs);
        self::assertStringNotContainsString('TEST-secret', json_encode($result->render(), JSON_THROW_ON_ERROR));
    }

    public function testLockedDialogsDrawersDropdownsAndSearches(): void
    {
        $this->boot(props: ['request' => ['query' => ['parent' => 'site', '_json' => '1']]]);
        $this->signIn();

        $dialog = $this->call(PanelGuard::route(
            $this->route('dialogs/license', fn () => [], ['area' => 'system', 'type' => 'dialog']),
            'dialogs/license',
            'GET',
        ));
        self::assertSame(
            ['component' => 'k-sudo-dialog', 'props' => ['retry' => ['dialog' => 'license?parent=site']]],
            $dialog,
        );

        $drawer = $this->call(PanelGuard::route(
            $this->route('drawers/pages/(:any)/fields/(:any)', fn () => [], ['area' => 'site', 'type' => 'drawer']),
            'drawers/pages/vault/fields/code',
            'GET',
        ));
        self::assertSame('k-sudo-drawer', $drawer['component']);
        self::assertSame(['drawer' => 'pages/vault/fields/code?parent=site'], $drawer['props']['retry']);

        $dropdown = $this->call(PanelGuard::route(
            $this->route('dropdowns/pages/(:any)', fn () => [], ['area' => 'site', 'type' => 'dropdown']),
            'dropdowns/pages/vault',
            'GET',
        ));
        // The unlock dialog verifies for the dropdown's path.
        self::assertSame('sudo?path=dropdowns%2Fpages%2Fvault', $dropdown[0]['dialog']);

        $search = $this->call(PanelGuard::route(
            $this->route('search/system', fn () => ['TEST-result'], ['area' => 'system', 'type' => 'search']),
            'search/system',
            'GET',
        ));
        self::assertSame([], $search);
    }

    public function testAddingCredentialsNeedsSudoMode(): void
    {
        $this->boot();
        $this->signIn();

        $drawer = $this->call(PanelGuard::route(
            $this->route('drawers/(account)/security/method/webauthn', fn () => [], ['area' => 'account', 'type' => 'drawer']),
            'drawers/account/security/method/webauthn',
            'GET',
        ));

        self::assertSame(['component' => 'k-sudo-drawer', 'props' => ['retry' => ['drawer' => 'account/security/method/webauthn']]], $drawer);
    }

    public function testLockedSubmissionsAndRequestsAreRefused(): void
    {
        $this->boot();
        $this->signIn();
        $route = PanelGuard::route(
            $this->route('dialogs/license', fn () => true, ['area' => 'system', 'type' => 'dialog'], 'POST'),
            'dialogs/license',
            'POST',
        );

        $this->expectException(SudoRequiredException::class);
        $this->call($route);
    }

    public function testUnlockedRoutesRunAndAreMarked(): void
    {
        $this->boot();
        $sudo = $this->unlock($this->signIn());
        $session = $this->kirby->auth()->session();
        $session->set(Sudo::GRANT, [...$session->get(Sudo::GRANT), 'expires' => time() + 40]);

        $view = $this->call(PanelGuard::route(
            $this->route('system', fn () => new View(component: 'k-system-view'), ['area' => 'system']),
            'system',
            'GET',
        ));
        $dialog = $this->call(PanelGuard::route(
            $this->route('dialogs/license', fn () => ['component' => 'k-license-dialog'], ['area' => 'system', 'type' => 'dialog']),
            'dialogs/license',
            'GET',
        ));

        self::assertSame('k-system-view', $view->component);
        self::assertTrue($view->attrs['sudo']);
        self::assertSame(['component' => 'k-license-dialog', 'props' => ['sudo' => true]], $dialog);
        // Access to protected content counts as activity.
        self::assertGreaterThan(290, $sudo->remaining());
    }

    public function testLockedViewsLoseProtectedFieldValues(): void
    {
        $this->boot();
        $this->signIn();
        // Kirby binds route actions to their route, so the view is built first.
        $site = $this->siteView();
        $route = $this->route('site', fn () => $site, ['area' => 'site']);

        $view = $this->call(PanelGuard::route($route, 'site', 'GET'));

        self::assertInstanceOf(View::class, $view);
        self::assertSame('k-site-view', $view->component);
        self::assertTrue($view->attrs['sudo']);
        self::assertSame(['notes' => 'Public'], (array) $view->attrs['versions']['latest']);
        self::assertSame(['notes' => 'Public'], (array) $view->attrs['versions']['changes']);
        self::assertSame(
            ['name' => 'apikey', 'type' => 'sudo', 'label' => 'API key', 'width' => '1/2', 'hidden' => false, 'saveable' => false, 'sudo' => true],
            $view->attrs['tab']['columns'][0]['fields']['apikey'],
        );
        self::assertSame('textarea', $view->attrs['tab']['columns'][0]['fields']['notes']['type']);
        self::assertStringNotContainsString('TEST-key', json_encode($view->render(), JSON_THROW_ON_ERROR));
    }

    public function testLockedCollectionKeepsOnlyItsLabelAndDisplayMode(): void
    {
        $view = new View(
            component: 'k-page-view',
            tab: ['columns' => [['fields' => [
                'contacts' => ['type' => 'structure', 'label' => 'Contacts', 'value' => 'TEST-private'],
            ]]]],
        );

        PanelGuard::redact($view, ['contacts'], strictFields: ['contacts']);

        $field = $view->attrs['tab']['columns'][0]['fields']['contacts'];
        self::assertTrue($field['collection']);
        self::assertTrue($field['strictField']);
        self::assertFalse($field['saveable']);
        self::assertArrayNotHasKey('value', $field);
    }

    public function testUnlockedViewsKeepProtectedFieldValues(): void
    {
        $this->boot();
        $this->unlock($this->signIn());
        $site = $this->siteView();

        $view = $this->call(PanelGuard::route(
            $this->route('site', fn () => $site, ['area' => 'site']),
            'site',
            'GET',
        ));

        self::assertSame('TEST-key', $view->attrs['versions']['latest']->apikey);
        self::assertSame('text', $view->attrs['tab']['columns'][0]['fields']['apikey']['type']);
        self::assertTrue($view->attrs['sudo']);
    }

    public function testReplacementKeepsPatternAttributesAndArguments(): void
    {
        $this->boot();
        $this->signIn();
        $route = $this->route('pages/(:any)', fn (string $id) => $id, ['area' => 'site']);
        $route->parse($route->pattern(), 'pages/vault');

        $replacement = PanelGuard::route($route, 'pages/vault', 'GET');

        self::assertNotSame($route, $replacement);
        self::assertSame($route->pattern(), $replacement->pattern());
        self::assertSame($route->attributes(), $replacement->attributes());
        self::assertSame(['vault'], $replacement->arguments());
    }

    private function siteView(): View
    {
        return new View(
            component: 'k-site-view',
            versions: [
                'latest' => (object) ['notes' => 'Public', 'apikey' => 'TEST-key'],
                'changes' => (object) ['notes' => 'Public', 'APIKEY' => 'TEST-key'],
            ],
            tab: [
                'name' => 'main',
                'columns' => [[
                    'width' => '1/1',
                    'fields' => [
                        'notes' => ['name' => 'notes', 'type' => 'textarea'],
                        'apikey' => ['name' => 'apikey', 'type' => 'text', 'label' => 'API key', 'width' => '1/2', 'required' => true],
                    ],
                ]],
            ],
        );
    }

    /** @param array<string, mixed> $attributes */
    private function route(string $pattern, Closure $action, array $attributes = [], string $method = 'GET'): Route
    {
        return new Route($pattern, $method, $action, [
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
