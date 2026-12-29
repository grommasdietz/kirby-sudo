<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Exception\VerificationException;
use GrommasDietz\Sudo\MenuButton;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use Kirby\Cms\User;
use Kirby\Email\Email;
use Kirby\Toolkit\Totp;

final class SudoTest extends SudoTestCase
{
    public function testSessionStartsLockedAndPasswordUnlocksIt(): void
    {
        $this->boot();
        $user = $this->signIn();
        $sudo = Sudo::for($user);

        self::assertFalse($sudo->unlocked());
        self::assertFalse(Sudo::active());
        self::assertSame([
            'unlocked' => false,
            'expiresIn' => 0,
            'endsIn' => null,
            'timeout' => 300,
            'methods' => ['password'],
            'menu' => true,
            'scopes' => [],
        ], $sudo->state());
        self::assertSame(['method' => 'password'], $sudo->begin('password'));

        $sudo->unlock('password', self::PASSWORD);

        self::assertTrue($sudo->unlocked());
        self::assertTrue(Sudo::active());
        self::assertGreaterThan(290, $sudo->remaining());

        $sudo->lock();

        self::assertFalse($sudo->unlocked());
    }

    public function testFailedVerificationNeverSignsTheUserOut(): void
    {
        $failed = [];
        $this->boot(props: ['hooks' => [
            'grommasdietz.sudo.unlock:failed' => function (User $user, string $method) use (&$failed): void {
                $failed[] = $method;
            },
        ]]);
        $user = $this->signIn();

        try {
            Sudo::for($user)->unlock('password', 'TEST-wrong-password');
            self::fail('A wrong password must not unlock sudo mode.');
        } catch (VerificationException $exception) {
            self::assertSame(403, $exception->getHttpCode());
            self::assertSame('error.grommasdietz.sudo.failed', $exception->getKey());
        }

        self::assertFalse(Sudo::active());
        self::assertSame($user->id(), $this->kirby->user()?->id());
        self::assertSame(['password'], $failed);
        self::assertNotSame([], $this->kirby->auth()->log());
    }

    public function testMethodsFollowTheConfiguredOrderAndTheUsersCredentials(): void
    {
        $this->boot(['methods' => ['password', 'totp', 'email', 'sms']]);
        $user = $this->signIn();

        self::assertSame(['password', 'email'], Sudo::for($user)->methods());

        $user->updateSecret('totp', (new Totp())->secret());

        self::assertSame(['password', 'totp', 'email'], Sudo::for($user)->methods());
    }

    public function testAuthenticatorCodeUnlocksAfterAChallenge(): void
    {
        $this->boot();
        $user = $this->signIn();
        $totp = new Totp();
        $user->updateSecret('totp', $totp->secret());
        $sudo = Sudo::for($user);

        self::assertSame(['totp', 'password'], $sudo->methods());

        try {
            $sudo->unlock('totp', $totp->generate());
            self::fail('A code without a started challenge must not unlock sudo mode.');
        } catch (VerificationException $exception) {
            self::assertSame(409, $exception->getHttpCode());
        }

        self::assertSame(['method' => 'totp'], $sudo->begin('totp'));

        try {
            $sudo->unlock('totp', $totp->generate() === '000000' ? '111111' : '000000');
            self::fail('A wrong code must not unlock sudo mode.');
        } catch (VerificationException $exception) {
            self::assertSame(403, $exception->getHttpCode());
        }

        // A code stays valid for a retry within the challenge's lifetime.
        $sudo->unlock('totp', $totp->generate());

        self::assertTrue($sudo->unlocked());
        self::assertNull($this->kirby->auth()->session()->get(Sudo::PENDING));
    }

    public function testAnEmailCodeUnlocksAndCountsAgainstTheRateLimit(): void
    {
        $this->boot(['methods' => ['email', 'password']], [
            'options' => ['auth' => ['challenge' => ['email' => ['from' => 'noreply@example.invalid']]]],
        ]);
        $user = $this->signIn();
        $sudo = Sudo::for($user);
        Email::$debug = true;
        Email::$emails = [];

        try {
            // A site that lists the email code accepts it from every user.
            self::assertSame(['email', 'password'], $sudo->methods());
            self::assertSame(['method' => 'email'], $sudo->begin('email'));

            self::assertCount(1, Email::$emails);
            self::assertSame(1, preg_match('~\b(\d{3}) (\d{3})\b~', Email::$emails[0]->body()->text(), $code));
            // Like Kirby's login, every sent code counts.
            self::assertSame(1, $this->kirby->auth()->limits()->log()['by-email']['sudo@example.invalid']['trials'] ?? null);

            try {
                $sudo->unlock('email', '000000' === $code[1] . $code[2] ? '111111' : '000000');
                self::fail('A wrong code must not unlock sudo mode.');
            } catch (VerificationException $exception) {
                self::assertSame(403, $exception->getHttpCode());
            }

            // The code stays valid for a retry, with or without its space.
            $sudo->unlock('email', $code[1] . ' ' . $code[2]);
            self::assertTrue($sudo->unlocked());
        } finally {
            Email::$debug = false;
            Email::$emails = [];
        }
    }

    public function testTheSharedRateLimitStopsFurtherAttempts(): void
    {
        $this->boot(props: ['options' => ['auth' => ['trials' => 2]]]);
        $user = $this->signIn();
        $user->updateSecret('totp', (new Totp())->secret());
        $sudo = Sudo::for($user);

        foreach ([1, 2] as $attempt) {
            try {
                $sudo->unlock('password', 'TEST-wrong-password-' . $attempt);
            } catch (VerificationException $exception) {
                self::assertSame(403, $exception->getHttpCode());
            }
        }

        // The right password does not help once the limit is reached.
        foreach ([fn () => $sudo->unlock('password', self::PASSWORD), fn () => $sudo->begin('totp')] as $attempt) {
            try {
                $attempt();
                self::fail('A blocked account must not verify.');
            } catch (VerificationException $exception) {
                self::assertSame(429, $exception->getHttpCode());
                self::assertSame('error.grommasdietz.sudo.rateLimited', $exception->getKey());
            }
        }

        self::assertFalse($sudo->unlocked());
        // Never a 401: the user stays signed in.
        self::assertSame($user->id(), $this->kirby->user()?->id());
    }

    public function testUnconfiguredMethodsAreRefused(): void
    {
        $this->boot();
        $user = $this->signIn();

        try {
            Sudo::for($user)->begin('email');
            self::fail('A method that the site does not list must be refused.');
        } catch (VerificationException $exception) {
            self::assertSame(400, $exception->getHttpCode());
            self::assertSame('error.grommasdietz.sudo.unavailable', $exception->getKey());
        }
    }

    public function testTimeoutIsClampedAndActivityExtendsTheGrant(): void
    {
        $this->boot(['timeout' => 5]);
        $user = $this->signIn();
        $sudo = $this->unlock($user);

        self::assertSame(Sudo::MIN_TIMEOUT, $sudo->timeout());

        $session = $this->kirby->auth()->session();
        $grant = $session->get(Sudo::GRANT);
        $session->set(Sudo::GRANT, [...$grant, 'expires' => time() + 3]);

        self::assertLessThanOrEqual(3, $sudo->remaining());

        $sudo->touch();

        self::assertGreaterThan(20, $sudo->remaining());

        $session->set(Sudo::GRANT, [...$grant, 'expires' => time() - 1]);
        $sudo->touch();

        self::assertFalse($sudo->unlocked());
    }

    public function testGrantBelongsToTheUserWhoUnlocked(): void
    {
        $this->boot();
        $first = $this->signIn('first@example.invalid');
        $this->unlock($first);
        $second = $this->signIn('second@example.invalid');

        self::assertTrue(Sudo::for($first)->unlocked());
        self::assertFalse(Sudo::for($second)->unlocked());
        self::assertFalse(Sudo::active());
    }

    public function testEnsureRequiresSudoMode(): void
    {
        $this->boot();
        $user = $this->signIn();

        try {
            Sudo::ensure();
            self::fail('A locked session must not pass.');
        } catch (SudoRequiredException $exception) {
            self::assertSame(423, $exception->getHttpCode());
            self::assertSame('error.grommasdietz.sudo.required', $exception->getKey());
        }

        $this->unlock($user);
        Sudo::ensure();

        $this->addToAssertionCount(1);
    }

    public function testAnAreaDecidesWhetherItsChecksNeedSudoMode(): void
    {
        $this->boot(['areas' => ['ledger' => 'area', 'office' => false]], [
            'areas' => [
                'banking' => fn () => ['label' => 'Banking', 'sudo' => 'values'],
                'ledger' => fn () => ['label' => 'Ledger'],
                'office' => fn () => ['label' => 'Office', 'sudo' => 'values'],
            ],
        ]);
        $user = $this->signIn();

        self::assertSame('values', Sudo::area('banking'));
        self::assertSame('area', Sudo::area('ledger'));
        self::assertNull(Sudo::area('office'));

        // An area that needs no sudo mode shows its values and passes its checks.
        self::assertTrue(Sudo::active('office'));
        Sudo::ensure('office');

        foreach (['banking', 'ledger'] as $area) {
            self::assertFalse(Sudo::active($area));

            try {
                Sudo::ensure($area);
                self::fail('A locked session must not pass the checks of ' . $area . '.');
            } catch (SudoRequiredException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->unlock($user);

        self::assertTrue(Sudo::active('banking'));
        Sudo::ensure('banking');
        Sudo::ensure('ledger');
    }

    public function testImpersonationAndMissingUsersHaveNoSudoMode(): void
    {
        $this->boot();

        self::assertNull(Sudo::current());

        $this->kirby->impersonate('kirby');

        self::assertNull(Sudo::current());
        self::assertFalse(Sudo::active());
    }

    public function testHooksReportUnlockAndLock(): void
    {
        $events = [];
        $this->boot(props: ['hooks' => [
            'grommasdietz.sudo.unlock:after' => function (User $user, string $method) use (&$events): void {
                $events[] = 'unlock:' . $method;
            },
            'grommasdietz.sudo.lock:after' => function (User $user, string $reason) use (&$events): void {
                $events[] = 'lock:' . $reason;
            },
        ]]);
        $user = $this->signIn();
        $sudo = $this->unlock($user);

        // A stale timer cannot end a grant another tab just extended.
        $sudo->touch();
        $sudo->lock('timeout');
        self::assertTrue($sudo->unlocked());
        self::assertSame(['unlock:password'], $events);

        $session = $this->kirby->auth()->session();
        $session->set(Sudo::GRANT, [...$session->get(Sudo::GRANT), 'expires' => time()]);
        $sudo->lock('timeout');
        self::assertNull($session->get(Sudo::GRANT));
        // A locked session reports nothing.
        $sudo->lock('timeout');
        $sudo->lock();

        self::assertSame(['unlock:password', 'lock:timeout'], $events);

        $sudo = $this->unlock($user);
        $sudo->lock();
        $this->unlock($user);
        $user->logout($session);

        self::assertSame(['unlock:password', 'lock:timeout', 'unlock:password', 'lock:manual', 'unlock:password', 'lock:logout'], $events);
    }

    public function testLogoutEndsSudoMode(): void
    {
        $this->boot();
        $user = $this->signIn();
        $this->unlock($user);
        $session = $this->kirby->auth()->session();

        $user->logout($session);

        self::assertNull($session->get(Sudo::GRANT));
    }

    public function testTimeoutHasAnUpperLimit(): void
    {
        $this->boot(['timeout' => 86400]);

        self::assertSame(Sudo::MAX_TIMEOUT, Sudo::for($this->signIn())->timeout());
    }

    public function testActivityExtendsTheGrantWithoutLimitByDefault(): void
    {
        $this->boot();
        $sudo = $this->unlock($this->signIn());

        $this->verifiedAgo(86400);
        $sudo->touch();

        self::assertFalse($sudo->duration());
        self::assertGreaterThan(290, $sudo->remaining());
        self::assertNull($sudo->state()['endsIn']);
    }

    public function testDurationEndsTheGrantWhateverTheActivity(): void
    {
        $this->boot(['timeout' => 300, 'duration' => 900]);
        $user = $this->signIn();
        $sudo = $this->unlock($user);

        self::assertSame(300, $sudo->timeout());
        self::assertSame(900, $sudo->duration());
        self::assertGreaterThan(890, $sudo->state()['endsIn']);

        // Activity extends the grant only up to the limit.
        $this->verifiedAgo(800);
        $sudo->touch();

        self::assertTrue($sudo->unlocked());
        self::assertLessThanOrEqual(100, $sudo->remaining());
        self::assertGreaterThan(90, $sudo->remaining());
        self::assertSame($sudo->state()['expiresIn'], $sudo->state()['endsIn']);

        $this->verifiedAgo(900);
        $sudo->touch();

        self::assertFalse($sudo->unlocked());
        self::assertNull($sudo->state()['endsIn']);

        try {
            Sudo::ensure();
            self::fail('A grant must not outlast the duration.');
        } catch (SudoRequiredException $exception) {
            self::assertSame(423, $exception->getHttpCode());
        }

        // A new verification starts the time again.
        $this->unlock($user);

        self::assertGreaterThan(290, $sudo->remaining());
        self::assertGreaterThan(890, $sudo->state()['endsIn']);
    }

    public function testDurationUpToTheTimeoutIsAFixedTime(): void
    {
        $this->boot(['timeout' => 900, 'duration' => 900]);
        $sudo = $this->unlock($this->signIn());

        $this->verifiedAgo(600);
        $sudo->touch();

        self::assertLessThanOrEqual(300, $sudo->remaining());

        $this->boot(['timeout' => 300, 'duration' => 120]);
        $sudo = $this->unlock($this->signIn());

        // The Panel names the time that applies.
        self::assertSame(120, $sudo->state()['timeout']);
        self::assertLessThanOrEqual(120, $sudo->remaining());
    }

    public function testInactivityEndsTheGrantBeforeTheDuration(): void
    {
        $this->boot(['timeout' => 300, 'duration' => 900]);
        $sudo = $this->unlock($this->signIn());
        $session = $this->kirby->auth()->session();

        $session->set(Sudo::GRANT, [...$session->get(Sudo::GRANT), 'expires' => time() - 1]);

        self::assertFalse($sudo->unlocked());
    }

    public function testDurationNeverTurnsAnUnusableValueIntoNoLimit(): void
    {
        foreach ([0, -1, 5, true, 'never'] as $duration) {
            $this->boot(['duration' => $duration]);

            self::assertSame(Sudo::MIN_TIMEOUT, Sudo::for($this->signIn())->duration());
        }

        // A grant without a verification time cannot prove that it is recent.
        $this->boot(['duration' => 900]);
        $sudo = $this->unlock($this->signIn());
        $session = $this->kirby->auth()->session();
        $grant = $session->get(Sudo::GRANT);
        unset($grant['verifiedAt']);
        $session->set(Sudo::GRANT, $grant);

        self::assertFalse($sudo->unlocked());
    }

    public function testMenuOptionAndButton(): void
    {
        $this->boot(['menu' => false]);
        $user = $this->signIn();

        self::assertFalse(Sudo::for($user)->state()['menu']);
        self::assertInstanceOf(MenuButton::class, Sudo::menuButton());
        self::assertSame(
            ['component' => 'k-sudo-menu-button', 'key' => 'sudo', 'props' => []],
            Sudo::menuButton()->render(),
        );
    }

    /** Dates the verification of the current grant back. */
    private function verifiedAgo(int $seconds): void
    {
        $session = $this->kirby->auth()->session();
        $session->set(Sudo::GRANT, [...$session->get(Sudo::GRANT), 'verifiedAt' => time() - $seconds]);
    }
}
