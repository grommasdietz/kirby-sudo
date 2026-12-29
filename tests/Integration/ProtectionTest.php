<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;

final class ProtectionTest extends SudoTestCase
{
    public function testAreasComeFromTheOptionAndFromAreaDefinitions(): void
    {
        $kirby = $this->boot(['areas' => ['system', 'users' => true, 'reports' => false]], [
            'areas' => [
                'reports' => fn () => ['label' => 'Reports', 'sudo' => true],
                'vault' => fn () => ['label' => 'Vault', 'sudo' => true],
                'notes' => ['label' => 'Notes'],
            ],
        ]);
        $protection = Protection::for($kirby);

        self::assertTrue($protection->area('system'));
        self::assertTrue($protection->area('users'));
        self::assertTrue($protection->area('vault'));
        // The site's option wins over the area's own default.
        self::assertFalse($protection->area('reports'));
        self::assertFalse($protection->area('notes'));
        self::assertFalse($protection->area('site'));
        self::assertFalse($protection->area('sudo'));
        self::assertFalse($protection->area(null));
    }

    public function testAreasNeedSudoModeAsAWholeOrForTheirValues(): void
    {
        $kirby = $this->boot(['areas' => ['system', 'reports', 'ledger' => 'area', 'office' => false, 'users' => 'values']], [
            'areas' => [
                'banking' => fn () => ['label' => 'Banking', 'sudo' => 'values'],
                'ledger' => fn () => ['label' => 'Ledger', 'sudo' => 'values'],
                'office' => fn () => ['label' => 'Office', 'sudo' => 'values'],
                'vault' => fn () => ['label' => 'Vault', 'sudo' => true],
                'notes' => fn () => ['label' => 'Notes', 'sudo' => 'sometimes'],
                'reports' => fn () => ['label' => 'Reports', 'sudo' => 'values'],
            ],
        ]);
        $protection = Protection::for($kirby);

        // A listed area keeps its own default mode, and is locked as a whole without one.
        self::assertSame(Protection::VALUES, $protection->mode('reports'));

        self::assertSame(Protection::AREA, $protection->mode('system'));
        self::assertSame(Protection::AREA, $protection->mode('vault'));
        self::assertSame(Protection::VALUES, $protection->mode('banking'));
        self::assertSame(Protection::VALUES, $protection->mode('users'));
        // The site's option wins over the area's own default.
        self::assertSame(Protection::AREA, $protection->mode('ledger'));
        self::assertNull($protection->mode('office'));
        self::assertNull($protection->mode('notes'));
        self::assertNull($protection->mode('site'));

        // Only an area that needs sudo mode as a whole is locked by the Panel guard.
        self::assertFalse($protection->area('banking'));
        self::assertTrue($protection->area('ledger'));
    }

    public function testPanelMenuEntriesCanProtectAreas(): void
    {
        $kirby = $this->boot(['areas' => ['ledger' => false, 'payroll' => 'strict']], [
            'options' => ['panel' => ['menu' => fn () => [
                'site' => ['label' => 'Overview', 'sudo' => true],
                'banking' => ['sudo' => true],
                'reports' => ['sudo' => 'strict'],
                'archive' => ['sudo' => ['mode' => 'area', 'strict' => true]],
                'ledger' => ['sudo' => true],
                'notes' => ['sudo' => false],
                'users',
                'sudo' => Sudo::menuButton(),
            ]]],
            'areas' => [
                'banking' => fn () => ['label' => 'Banking', 'sudo' => 'values'],
                'reports' => fn () => ['label' => 'Reports', 'sudo' => 'values'],
                'archive' => fn () => ['label' => 'Archive', 'sudo' => 'values'],
                'payroll' => fn () => ['label' => 'Payroll', 'sudo' => 'values'],
                'ledger' => fn () => ['label' => 'Ledger'],
                'notes' => fn () => ['label' => 'Notes', 'sudo' => true],
            ],
        ]);
        $protection = Protection::for($kirby);

        // `true` protects an area in its own mode, and as a whole without one.
        self::assertSame(Protection::AREA, $protection->mode('site'));
        self::assertSame(Protection::VALUES, $protection->mode('banking'));
        self::assertFalse($protection->strict('banking'));
        // `strict` keeps the area's own mode, in the menu and in the option.
        self::assertSame(Protection::VALUES, $protection->mode('reports'));
        self::assertTrue($protection->strict('reports'));
        self::assertSame(Protection::VALUES, $protection->mode('payroll'));
        self::assertTrue($protection->strict('payroll'));
        self::assertSame(Protection::AREA, $protection->mode('archive'));
        self::assertTrue($protection->strict('archive'));
        // The `areas` option wins over the menu.
        self::assertNull($protection->mode('ledger'));
        // The menu turns an area's own default off.
        self::assertNull($protection->mode('notes'));
        // Plain entries and the menu button protect nothing.
        self::assertNull($protection->mode('users'));
        self::assertNull($protection->mode('sudo'));
    }

    public function testABrokenMenuClosureProtectsNothing(): void
    {
        $kirby = $this->boot(['areas' => []], [
            'options' => ['panel' => ['menu' => fn () => throw new \RuntimeException('TEST-broken-menu')]],
        ]);

        self::assertNull(Protection::for($kirby)->mode('site'));
    }

    public function testBlueprintsProtectModelsAndFields(): void
    {
        $kirby = $this->boot();
        $this->signIn();
        $protection = Protection::for($kirby);
        $vault = $kirby->page('vault');

        self::assertNotNull($vault);
        self::assertTrue($protection->model($vault));
        self::assertSame([], $protection->fields($vault));
        self::assertFalse($protection->model($kirby->site()));
        self::assertSame(['apikey'], $protection->fields($kirby->site()));
        self::assertSame(['iban'], $protection->fields($kirby->user('sudo@example.invalid')));
        self::assertSame([], $protection->fields($kirby->page('about')));
    }

    public function testTargetsResolvePanelAndApiPaths(): void
    {
        $this->boot();
        $user = $this->signIn();

        $vault = Protection::target('pages/vault/changes/save');
        self::assertNotNull($vault);
        self::assertSame('vault', $vault['model']->id());
        self::assertSame('changes/save', $vault['rest']);
        self::assertNull($vault['field']);

        $field = Protection::target('site/fields/APIKEY/dialog');
        self::assertSame('apikey', $field['field'] ?? null);

        self::assertSame($user->id(), Protection::target('account')['model']->id() ?? null);
        self::assertNull(Protection::target('pages/missing'));
        self::assertNull(Protection::target('system'));
        self::assertNull(Protection::target('users'));
    }

    public function testProtectsCombinesModelsAndFieldRoutes(): void
    {
        $kirby = $this->boot();
        $this->signIn();
        $protection = Protection::for($kirby);

        self::assertTrue($protection->protects(Protection::target('pages/vault')));
        self::assertTrue($protection->protects(Protection::target('site/fields/apikey')));
        self::assertFalse($protection->protects(Protection::target('site/fields/notes')));
        self::assertFalse($protection->protects(Protection::target('site')));
        self::assertFalse($protection->protects(null));
    }

    public function testCredentialRoutesNeedSudoModeByDefault(): void
    {
        $protection = Protection::for($this->boot());

        self::assertTrue($protection->credentials('account/security'));
        self::assertTrue($protection->credentials('account/security/method/webauthn'));
        self::assertTrue($protection->credentials('users/abc/security/challenge/totp'));
        self::assertTrue($protection->credentials('account/changeEmail'));
        self::assertTrue($protection->credentials('users/abc/password'));
        self::assertFalse($protection->credentials('account/changeName'));
        self::assertFalse($protection->credentials('account'));

        $protection = Protection::for($this->boot(['credentials' => false]));

        self::assertFalse($protection->credentials('account/security/method/webauthn'));
    }

    public function testApiPatternsMatchAcrossSlashes(): void
    {
        $kirby = $this->boot(['api' => ['query', 'users/*']]);
        $protection = Protection::for($kirby);

        self::assertTrue($protection->api('query'));
        self::assertTrue($protection->api('/users/abc/avatar'));
        self::assertFalse($protection->api('users'));
        self::assertFalse($protection->api('pages/vault'));
    }
}
