<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;

final class ContentGuardTest extends SudoTestCase
{
    public function testLockedSessionsCannotChangeProtectedFields(): void
    {
        $kirby = $this->boot();
        $this->signIn();

        $site = $kirby->site()->update(['notes' => 'TEST-notes']);
        self::assertSame('TEST-notes', $site->notes()->value());

        // The same value is no change.
        $kirby->site()->update(['apikey' => 'playground-api-key-4711']);

        $this->expectException(SudoRequiredException::class);
        $kirby->site()->update(['apikey' => 'TEST-attacker']);
    }

    public function testProtectedFieldsOfUsers(): void
    {
        $this->boot();
        $user = $this->signIn();

        $user = $user->update(['phone' => '+49 000']);

        $this->expectException(SudoRequiredException::class);
        $user->update(['iban' => 'TEST-attacker']);
    }

    public function testEveryFieldOfAProtectedModel(): void
    {
        $kirby = $this->boot();
        $this->signIn();

        $this->expectException(SudoRequiredException::class);
        $kirby->page('vault')?->update(['code' => 'TEST-attacker']);
    }

    public function testFilesOfProtectedPagesAndProtectedFiles(): void
    {
        foreach (['vault/codes.csv', 'about/passport.csv'] as $id) {
            $kirby = $this->boot();
            $this->signIn();

            try {
                $kirby->file($id)?->update(['issuer' => 'TEST-attacker']);
                self::fail('A locked session must not change ' . $id . '.');
            } catch (SudoRequiredException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEveryFieldOfAProtectedAccount(): void
    {
        $kirby = $this->boot();
        $this->signIn();
        $client = $kirby->impersonate('kirby', fn () => $kirby->users()->create([
            'email' => 'client@example.invalid',
            'role' => 'client',
        ]));

        $this->expectException(SudoRequiredException::class);
        $client->update(['notes' => 'TEST-attacker']);
    }

    public function testAStrictPageAndItsFilesNeedTheirOwnUnlockInSudoMode(): void
    {
        $kirby = $this->boot();
        $sudo = $this->unlock($this->signIn());

        foreach ([fn () => $kirby->page('contract')?->update(['terms' => 'TEST-attacker']), fn () => $kirby->file('contract/terms.csv')?->update(['issuer' => 'TEST-attacker'])] as $update) {
            try {
                $update();
                self::fail('Sudo mode alone must not change a strict page or its files.');
            } catch (SudoRequiredException) {
                $this->addToAssertionCount(1);
            }
        }

        $sudo->unlock('password', self::PASSWORD, ['page:contract']);

        self::assertSame('TEST-terms', $kirby->page('contract')?->update(['terms' => 'TEST-terms'])->terms()->value());
        self::assertSame('TEST-issuer', $kirby->file('contract/terms.csv')?->update(['issuer' => 'TEST-issuer'])->issuer()->value());
    }

    public function testSudoModeAllowsChanges(): void
    {
        $kirby = $this->boot();
        $this->unlock($this->signIn());

        $vault = $kirby->page('vault')?->update(['code' => 'TEST-new-code']);
        $site = $kirby->site()->update(['apikey' => 'TEST-new-key']);

        self::assertSame('TEST-new-key', $site->apikey()->value());
        self::assertSame('TEST-new-code', $vault?->content()->get('code')->value());
    }

    public function testUpdatesWithoutASessionUserAreNotGuarded(): void
    {
        $kirby = $this->boot();
        $kirby->impersonate('kirby');

        $site = $kirby->site()->update(['apikey' => 'TEST-scheduled-rotation']);

        self::assertSame('TEST-scheduled-rotation', $site->apikey()->value());
    }

    public function testImpersonatingCodeOfASignedInUserIsNotGuarded(): void
    {
        $kirby = $this->boot();
        $this->signIn();

        $site = $kirby->impersonate('kirby', fn () => $kirby->site()->update(['apikey' => 'TEST-plugin-sync']));

        self::assertSame('TEST-plugin-sync', $site->apikey()->value());
    }
}
