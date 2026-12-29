<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Guard\ApiGuard;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use Kirby\Api\Api;
use Kirby\Cms\App;

final class ApiGuardTest extends SudoTestCase
{
    public function testPathIsRelativeToTheApiSlug(): void
    {
        $kirby = $this->boot(props: ['path' => 'api/pages/vault/children']);
        self::assertSame('pages/vault/children', ApiGuard::path($kirby));

        $kirby = $this->boot(props: ['path' => 'panel/site']);
        self::assertNull(ApiGuard::path($kirby));

        $kirby = $this->boot(props: ['path' => 'rest/site', 'options' => ['api' => ['slug' => 'rest']]]);
        self::assertSame('site', ApiGuard::path($kirby));
    }

    public function testProtectedModelsNeedSudoMode(): void
    {
        $kirby = $this->boot(props: ['path' => 'api/pages/vault/children']);
        $user = $this->signIn();

        $this->assertRefused($kirby->api());

        $this->unlock($user);
        ApiGuard::check($kirby->api());

        $this->addToAssertionCount(1);
    }

    public function testProtectedFieldRoutesNeedSudoMode(): void
    {
        $kirby = $this->boot(props: ['path' => 'api/site/fields/apikey/options']);
        $this->signIn();

        $this->assertRefused($kirby->api());
    }

    public function testConfiguredPatternsNeedSudoMode(): void
    {
        $kirby = $this->boot(['api' => ['query']], ['path' => 'api/query']);
        $this->signIn();

        $this->assertRefused($kirby->api());
    }

    public function testCredentialChangesNeedSudoMode(): void
    {
        $kirby = $this->boot(props: ['path' => 'api/account/password']);
        $this->signIn();

        $this->assertRefused($kirby->api());
    }

    public function testSudoAndSignInRoutesStayReachable(): void
    {
        foreach (['api/sudo', 'api/sudo/unlock', 'api/auth', 'api/site', 'api/pages/about'] as $path) {
            $kirby = $this->boot(props: ['path' => $path]);
            $this->signIn();

            ApiGuard::check($kirby->api());
        }

        $this->addToAssertionCount(5);
    }

    public function testFilesAndAccountsOfProtectedModelsNeedSudoMode(): void
    {
        $client = null;

        foreach (['pages/vault/files/codes.csv', 'pages/about/files/passport.csv', 'users/client'] as $path) {
            $kirby = $this->boot(props: ['path' => 'api/' . $path]);
            $this->signIn();
            $client = $kirby->impersonate('kirby', fn () => $kirby->users()->create([
                'id' => 'client',
                'email' => 'client@example.invalid',
                'role' => 'client',
            ]));

            $this->assertRefused($kirby->api());
        }

        self::assertSame('client', $client?->id());
    }

    public function testAStrictPageNeedsItsOwnUnlockInSudoMode(): void
    {
        $kirby = $this->boot(props: ['path' => 'api/pages/contract/files/terms.csv']);
        $sudo = $this->unlock($this->signIn());

        $this->assertRefused($kirby->api());

        $sudo->unlock('password', self::PASSWORD, ['page:contract']);
        ApiGuard::check($kirby->api());

        $this->addToAssertionCount(1);
    }

    public function testBasicAuthCannotHoldSudoMode(): void
    {
        // Routes that need no sudo mode stay open for basic auth.
        foreach (['pages/vault' => 423, 'pages/about' => 200] as $path => $status) {
            $kirby = $this->boot(props: [
                'path' => 'api/' . $path,
                'options' => ['api' => ['basicAuth' => true, 'allowInsecure' => true]],
                'request' => ['auth' => 'Basic ' . base64_encode('admin@kirby-sudo.test:playwright')],
            ]);

            self::assertSame('basic', $kirby->auth()->type());
            self::assertNull(Sudo::current());
            self::assertSame($status, $this->api($path)['code'], $path);
        }
    }

    public function testImpersonatingCodeIsNotGuarded(): void
    {
        $kirby = $this->boot(props: ['path' => 'api/pages/vault']);
        $kirby->impersonate('kirby');

        ApiGuard::check($kirby->api());

        $this->addToAssertionCount(1);
    }

    public function testSavingChangesToAProtectedFieldNeedsSudoMode(): void
    {
        $kirby = $this->bootSave(['apikey' => 'TEST-attacker']);
        $user = $this->signIn();

        $this->assertRefused($this->post($kirby->api()));

        $this->unlock($user);
        ApiGuard::check($this->post($kirby->api()));

        $this->addToAssertionCount(1);
    }

    public function testSavingOtherFieldsOrTheSameValueStaysPossible(): void
    {
        foreach ([['notes' => 'TEST-notes'], ['notes' => 'TEST-notes', 'apikey' => 'playground-api-key-4711']] as $input) {
            $kirby = $this->bootSave($input);
            $this->signIn();

            ApiGuard::check($this->post($kirby->api()));
        }

        $this->addToAssertionCount(2);
    }

    public function testChangesCompareStoredValues(): void
    {
        $kirby = $this->boot();
        $this->signIn();
        $site = $kirby->site();

        self::assertSame([], ApiGuard::changed($site, ['apikey'], ['notes' => 'x']));
        self::assertSame([], ApiGuard::changed($site, ['apikey'], ['APIKEY' => 'playground-api-key-4711']));
        self::assertSame(['apikey'], ApiGuard::changed($site, ['apikey'], ['apikey' => '']));
    }

    /** @param array<string, mixed> $input */
    private function bootSave(array $input): App
    {
        return $this->boot(props: [
            'path' => 'api/site/changes/save',
            'request' => ['method' => 'POST', 'body' => $input],
        ]);
    }

    private function post(Api $api): Api
    {
        return $api->clone(['requestMethod' => 'POST']);
    }

    private function assertRefused(Api $api): void
    {
        try {
            ApiGuard::check($api);
            self::fail('A locked session must not reach this route.');
        } catch (SudoRequiredException $exception) {
            self::assertSame(423, $exception->getHttpCode());
        }
    }
}
