<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Scope;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The areas of the playground's `playground-areas` plugin, through Kirby's
 * Panel router and API, in the three states of a session: locked, in sudo
 * mode, and with the strict unlock of the area. The browser tests and the
 * manual checks in the playground use the same areas.
 */
final class PlaygroundAreasTest extends SudoTestCase
{
    /**
     * [area, mode, strict, what each state shows: `values`, `layout` or `locked`]
     *
     * @return array<string, array{string, string|null, bool, array{locked: string, sudo: string, strict: string}}>
     */
    public static function areas(): array
    {
        return [
            'values, strict, declared by the plugin' => ['reports', 'values', true, ['locked' => 'layout', 'sudo' => 'layout', 'strict' => 'values']],
            'values, declared by the plugin' => ['payroll', 'values', false, ['locked' => 'layout', 'sudo' => 'values', 'strict' => 'values']],
            'area, declared by the plugin' => ['archive', 'area', false, ['locked' => 'locked', 'sudo' => 'values', 'strict' => 'values']],
            'area, set by the site for a plugin without support' => ['contacts', 'area', false, ['locked' => 'locked', 'sudo' => 'values', 'strict' => 'values']],
            'turned off by the site' => ['journal', null, false, ['locked' => 'values', 'sudo' => 'values', 'strict' => 'values']],
        ];
    }

    /** @param array{locked: string, sudo: string, strict: string} $shows */
    #[DataProvider('areas')]
    public function testTheAreaFollowsItsMode(string $area, string|null $mode, bool $strict, array $shows): void
    {
        $this->boot();

        self::assertSame($mode, Sudo::area($area));
        self::assertSame($strict ? Scope::area($area) : null, Sudo::scope($area));
        self::assertSame($strict, Protection::for($this->kirby)->strict($area));
    }

    /** @param array{locked: string, sudo: string, strict: string} $shows */
    #[DataProvider('areas')]
    public function testTheViewShowsOnlyWhatTheSessionMayOpen(string $area, string|null $mode, bool $strict, array $shows): void
    {
        foreach ($shows as $state => $expected) {
            // The view names itself as the tab's view, as on a reload.
            $this->request('panel/' . $area, query: ['_referrer' => $area]);
            $this->enter($state, $area);

            $view = $this->panel($area)['view'];
            $json = json_encode($view, JSON_THROW_ON_ERROR);
            $secret = $area . '-secret';

            match ($expected) {
                'locked' => self::assertSame('k-sudo-view', $view['component'], $state),
                default => self::assertSame('k-playground-area-view', $view['component'], $state),
            };

            if ($expected === 'values') {
                self::assertStringContainsString($secret, $json, $state);
                self::assertArrayNotHasKey('sudoLocked', $view['props'], $state);
            } else {
                self::assertStringNotContainsString($secret, $json, $state);
            }

            if ($expected === 'layout') {
                // The layout and what the Panel shows again on lock, without values.
                self::assertTrue($view['props']['sudoLocked'], $state);
                self::assertSame($area, $view['props']['area'], $state);
                self::assertNotSame([], $view['props']['labels'], $state);
            }

            // Views that depend on sudo mode reload when it starts or ends.
            self::assertSame($mode !== null, ($view['props']['sudo'] ?? false) === true, $state);
        }
    }

    /** @param array{locked: string, sudo: string, strict: string} $shows */
    #[DataProvider('areas')]
    public function testDialogsDrawersDropdownsAndSearchesNeedTheUnlockOfTheArea(string $area, string|null $mode, bool $strict, array $shows): void
    {
        foreach (['locked', 'sudo', 'strict'] as $state) {
            $this->request('panel/' . $area, query: ['_referrer' => $area]);
            $this->enter($state, $area);

            // Only the view is open in `values` mode. Its other routes follow the area.
            $open = $mode === null || $state === 'strict' || ($state === 'sudo' && $strict === false);

            $dialog = $this->panel('dialogs/' . $area . '/details')['dialog'];
            $drawer = $this->panel('drawers/' . $area . '/details')['drawer'];
            $dropdown = $this->panel('dropdowns/' . $area)['dropdown'];

            self::assertSame($open ? 'k-text-dialog' : 'k-sudo-dialog', $dialog['component'], $state);
            self::assertSame($open ? 'k-text-drawer' : 'k-sudo-drawer', $drawer['component'], $state);
            self::assertSame($open ? 'info' : 'unlock', $dropdown['options'][0]['icon'], $state);

            if ($open === false) {
                // In sudo mode, only the strict unlock of the area is missing.
                self::assertSame($state === 'sudo' ? true : null, $dialog['props']['strict'] ?? null, $state);
                self::assertStringNotContainsString($area . '-secret', json_encode([$dialog, $drawer, $dropdown], JSON_THROW_ON_ERROR));
            }

            if (in_array($area, ['archive', 'contacts'], true)) {
                $results = $this->panel('search/' . $area)['search']['results'];
                self::assertCount($open ? 1 : 0, $results, $state);
            }
        }
    }

    /**
     * [area, state, status, secret in the answer]
     *
     * @return array<string, array{string, string, int, bool}>
     */
    public static function routes(): array
    {
        return [
            // `ensure()` before the route's own `try` keeps the 423.
            'reports, locked' => ['reports', 'locked', 423, false],
            'reports, in sudo mode' => ['reports', 'sudo', 423, false],
            'reports, strict unlock' => ['reports', 'strict', 200, true],
            // `active()` leaves the values out instead.
            'payroll, locked' => ['payroll', 'locked', 200, false],
            'payroll, in sudo mode' => ['payroll', 'sudo', 200, true],
            'archive, locked' => ['archive', 'locked', 423, false],
            'archive, in sudo mode' => ['archive', 'sudo', 200, true],
            // The site's `api` option guards a plugin without support.
            'contacts, locked' => ['contacts', 'locked', 423, false],
            'contacts, in sudo mode' => ['contacts', 'sudo', 200, true],
            // `ensure()` passes for an area that the site turned off.
            'journal, locked' => ['journal', 'locked', 200, true],
        ];
    }

    #[DataProvider('routes')]
    public function testApiRoutesFollowTheArea(string $area, string $state, int $status, bool $secret): void
    {
        $this->request('api/playground/' . $area);
        $this->enter($state, $area);

        $response = $this->api('playground/' . $area);

        self::assertSame($status, $response['code'], $response['body']);
        self::assertSame($secret, str_contains($response['body'], $area . '-secret'));

        if ($status === 423) {
            self::assertSame('error.grommasdietz.sudo.required', $response['data']['key'] ?? null);
        }
    }

    /** Signs in and enters a state: `locked`, `sudo` or `strict`, which also holds the area's strict scope. */
    private function enter(string $state, string $area): void
    {
        $user = $this->signIn();

        if ($state === 'locked') {
            return;
        }

        Sudo::for($user)->unlock('password', self::PASSWORD, $state === 'strict' ? [Scope::area($area)] : []);
    }
}
