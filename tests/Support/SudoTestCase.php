<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Support;

use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\Tests\TestCase;
use Kirby\Cms\App;
use Kirby\Cms\User;
use Kirby\Filesystem\Dir;
use Kirby\Http\Response;

/**
 * Boots the playground with temporary accounts, sessions and content,
 * so that tests can sign in, unlock and change content without touching
 * the playground fixtures. The tests see what the Panel of the playground
 * shows, including the areas of its `playground-areas` plugin.
 *
 * - The config protects the `system` area, and the plugin areas
 *   `contacts` as a whole and `journal` not at all.
 * - Blueprints protect the `vault` page and its files, the `passport`
 *   file and `client` accounts, and the `contract` page and its files
 *   strictly.
 * - Field blueprints protect the `apikey` site field and the `iban` admin
 *   field, and the `balance` field of the `ledger` page strictly.
 * - The plugin declares `reports` as strict `values`, `payroll` as
 *   `values` and `archive` as a whole.
 */
abstract class SudoTestCase extends TestCase
{
    protected const string PASSWORD = 'TEST-sudo-password-2026';

    /** The CSRF token that the Panel sends with requests that are not views. */
    protected const string CSRF = 'TEST-csrf-token';

    /** @var list<string> */
    private array $temporary = [];

    protected function tearDown(): void
    {
        $this->endSession();

        parent::tearDown();

        foreach ($this->temporary as $temporary) {
            Dir::remove($temporary);
        }
    }

    /**
     * @param array<string, mixed> $options Plugin and Kirby options.
     * @param array<string, mixed> $props Further App props, such as `path`, `request` or `areas`.
     */
    protected function boot(array $options = [], array $props = []): App
    {
        // A test may boot once per request. The earlier session ends first.
        $this->endSession();

        $temporary = $this->temporary[] = sys_get_temp_dir() . '/kirby-sudo-' . bin2hex(random_bytes(6));

        foreach (['accounts', 'sessions', 'cache'] as $directory) {
            Dir::make($temporary . '/' . $directory, true);
        }

        Dir::copy(dirname(__DIR__, 2) . '/playground/content', $temporary . '/content');

        return $this->bootKirby(array_replace_recursive([
            'roots' => [
                'accounts' => $temporary . '/accounts',
                'cache' => $temporary . '/cache',
                'content' => $temporary . '/content',
                'sessions' => $temporary . '/sessions',
            ],
            'options' => [
                'grommasdietz.sudo' => ['areas' => ['system'], ...$options],
            ],
        ], $props), [
            'playground-areas' => dirname(__DIR__, 2) . '/playground/site/plugins/playground-areas',
        ]);
    }

    /**
     * Boots Kirby for one request of the Panel to a Panel or API path. The
     * request carries the Panel's CSRF token and asks for JSON, like the
     * Panel's own requests.
     *
     * @param array<string, mixed> $options Plugin options.
     * @param array<string, mixed> $query Further query parameters, such as `_referrer`.
     * @param array<string, mixed> $body
     */
    protected function request(
        string $path,
        array $options = [],
        array $query = [],
        string $method = 'GET',
        array $body = [],
    ): App {
        return $this->boot($options, [
            'path' => $path,
            'options' => ['api' => ['csrf' => self::CSRF]],
            'request' => [
                'method' => $method,
                'query' => ['_json' => '1', 'csrf' => self::CSRF, ...$query],
                'body' => $body,
            ],
        ]);
    }

    /**
     * Kirby's answer to a Panel request through its own router, with the
     * plugin's hooks: the view, dialog, drawer, dropdown or search state
     * that the Panel receives, and the status code.
     *
     * @return array<string, mixed>
     */
    protected function panel(string $path): array
    {
        $response = $this->kirby->panel()->router()->call($path);
        self::assertNotNull($response);

        /** @var array<string, mixed> $state */
        $state = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);

        return ['code' => $response->code(), ...$state];
    }

    /**
     * Kirby's answer to an API request through its own router, with the
     * plugin's authentication handler. Like Kirby's own API route, it
     * passes on the body, headers and query of the request.
     *
     * @return array{code: int, body: string, data: array<array-key, mixed>}
     */
    protected function api(string $path, string $method = 'GET'): array
    {
        $request = $this->kirby->request();
        $response = $this->kirby->api()->render($path, $method, [
            'body' => $request->body()->toArray(),
            'files' => $request->files()->toArray(),
            'headers' => $request->headers(),
            'query' => $request->query()->toArray(),
        ]);
        self::assertInstanceOf(Response::class, $response);

        $data = json_decode($response->body(), true);

        return ['code' => $response->code(), 'body' => $response->body(), 'data' => is_array($data) ? $data : []];
    }

    /** Removes the session before its file disappears with the temporary roots. */
    private function endSession(): void
    {
        if (isset($this->kirby) === false) {
            return;
        }

        try {
            $this->kirby->auth()->session()->destroy();
        } catch (\Throwable) {
            // No session was started.
        }
    }

    /** Creates an admin and signs them in to the current session. */
    protected function signIn(string $email = 'sudo@example.invalid'): User
    {
        $this->kirby->impersonate('kirby');

        $user = $this->kirby->users()->create([
            'email' => $email,
            'role' => 'admin',
            'password' => self::PASSWORD,
            'content' => ['iban' => 'TEST-IBAN-0000'],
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
