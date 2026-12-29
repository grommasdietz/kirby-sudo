<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo;

use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Exception\VerificationException;
use GrommasDietz\Sudo\Guard\PanelGuard;
use Kirby\Auth\Challenge;
use Kirby\Auth\Exception\RateLimitException;
use Kirby\Auth\Pending;
use Kirby\Cms\App;
use Kirby\Cms\User;
use Kirby\Session\Session;
use SensitiveParameter;
use Throwable;

/**
 * Sudo mode for the current Panel session.
 *
 * A user enters sudo mode by completing one of their own Kirby credentials
 * again: a passkey, an authenticator code, the password or another enabled
 * Kirby challenge. The grant belongs to the session and the user and ends
 * after `timeout` seconds without activity, `duration` seconds after the
 * verification when the site sets one, on lock or on logout.
 *
 * Plugins check it with `Sudo::active()` or `Sudo::ensure()`. With the ID
 * of their Panel area, both follow how the site protects that area.
 */
final class Sudo
{
    public const string GRANT = 'grommasdietz.sudo.grant';
    public const string PENDING = 'grommasdietz.sudo.pending';

    /** @var list<string> */
    public const array DEFAULT_METHODS = ['webauthn', 'totp', 'password'];
    public const int DEFAULT_TIMEOUT = 300;
    public const int MIN_TIMEOUT = 30;
    public const int MAX_TIMEOUT = 3600;

    private function __construct(
        private readonly App $kirby,
        private readonly User $user,
    ) {
    }

    public static function for(User $user): self
    {
        return new self($user->kirby(), $user);
    }

    /**
     * Sudo mode of the user signed in to the current session.
     *
     * Returns null without a session user, for basic auth, which cannot keep
     * a grant, and outside of a Kirby request. Impersonation does not change
     * the session user, so code that impersonates still sees the real grant.
     */
    public static function current(): self|null
    {
        $kirby = App::instance(null, true);

        if ($kirby === null) {
            return null;
        }

        try {
            $auth = $kirby->auth();

            if ($auth->type(false) !== 'session') {
                return null;
            }

            $user = $auth->user(null, false);
        } catch (Throwable) {
            return null;
        }

        return $user instanceof User ? new self($kirby, $user) : null;
    }

    /**
     * Whether the current session is in sudo mode. With an area ID, also
     * true when the site protects that area in neither mode, so a plugin
     * shows its values. A strict area also needs its own unlock.
     */
    public static function active(string|null $area = null): bool
    {
        if ($area !== null && self::area($area) === null) {
            return true;
        }

        $scope = $area !== null ? self::scope($area) : null;

        return self::current()?->allows($scope !== null ? [$scope] : []) ?? false;
    }

    /**
     * Requires sudo mode for the current request and extends it. With an
     * area ID, only when the site protects that area in either mode, and
     * with the area's own unlock when it is strict.
     *
     * @throws SudoRequiredException
     */
    public static function ensure(string|null $area = null): void
    {
        if ($area !== null && self::area($area) === null) {
            return;
        }

        $scope = $area !== null ? self::scope($area) : null;
        $sudo = self::current();

        if ($sudo === null || $sudo->allows($scope !== null ? [$scope] : []) === false) {
            throw new SudoRequiredException();
        }

        $sudo->touch();
    }

    /**
     * How the site protects a Panel area: `area` locks it as a whole,
     * `values` leaves it open for its plugin to hide protected values, and
     * null needs no sudo mode. The `areas` option wins over the area's own
     * `'sudo'` default.
     *
     * @return Protection::AREA|Protection::VALUES|null
     */
    public static function area(string $id): string|null
    {
        $kirby = App::instance(null, true);

        return $kirby !== null ? Protection::for($kirby)->mode($id) : null;
    }

    /**
     * The strict scope of a Panel area, such as `area:banking`, or null when
     * the area needs no strict unlock. Panel code passes it to
     * `this.$sudo.allows()`.
     */
    public static function scope(string $area): string|null
    {
        $kirby = App::instance(null, true);

        if ($kirby === null) {
            return null;
        }

        $protection = Protection::for($kirby);

        return $protection->mode($area) !== null && $protection->strict($area) ? Scope::area($area) : null;
    }

    /**
     * Props of the locked field that stands in for a protected field, for a
     * plugin that renders a form of its own while a field is locked. `$props`
     * are the field's own props, such as its label, width and type. The
     * placeholder has no value and is never submitted, so the plugin leaves
     * the field's value out as well.
     *
     * @param array<array-key, mixed> $props
     * @return array<string, mixed>
     */
    public static function placeholder(string $name, array $props, bool $strict = false): array
    {
        return PanelGuard::placeholder($name, $props, self::current()?->unlocked() ?? false, $strict);
    }

    /** The lock button, to place it with a custom `panel.menu` option. */
    public static function menuButton(): MenuButton
    {
        return new MenuButton();
    }

    public function user(): User
    {
        return $this->user;
    }

    /**
     * Configured verification methods in order of preference.
     *
     * @return list<string>
     */
    public function configuredMethods(): array
    {
        $option = $this->kirby->option('grommasdietz.sudo.methods', self::DEFAULT_METHODS);
        $methods = [];

        foreach (is_array($option) ? $option : [$option] as $method) {
            if (is_string($method) && trim($method) !== '') {
                $methods[] = strtolower(trim($method));
            }
        }

        return array_values(array_unique($methods));
    }

    /**
     * Verification methods this user can complete, in configured order.
     *
     * @return list<string>
     */
    public function methods(): array
    {
        $enabled = $this->enabledChallenges();
        $available = [];

        foreach ($this->configuredMethods() as $method) {
            if ($method === 'password') {
                if ($this->user->hasPassword()) {
                    $available[] = $method;
                }

                continue;
            }

            if (in_array($method, $enabled, true) === false) {
                continue;
            }

            // A site that lists the email code accepts it from every user,
            // whether or not they turned it on as their second factor.
            if ($method === 'email') {
                $available[] = $method;

                continue;
            }

            try {
                if ($this->challenge($method)->isAvailable()) {
                    $available[] = $method;
                }
            } catch (Throwable) {
                // A broken or unregistered challenge is not offered.
            }
        }

        return $available;
    }

    /** Seconds without activity until sudo mode ends, never longer than `duration()`. */
    public function timeout(): int
    {
        $timeout = (int)$this->kirby->option('grommasdietz.sudo.timeout', self::DEFAULT_TIMEOUT);
        $timeout = min(self::MAX_TIMEOUT, max(self::MIN_TIMEOUT, $timeout));
        $duration = $this->duration();

        return $duration === false ? $timeout : min($timeout, $duration);
    }

    /**
     * Seconds after a verification until sudo mode ends, whatever the
     * activity, or false without such a limit.
     */
    public function duration(): int|false
    {
        $duration = $this->kirby->option('grommasdietz.sudo.duration', false);

        return $duration === false || $duration === null ? false : max(self::MIN_TIMEOUT, (int)$duration);
    }

    public function unlocked(): bool
    {
        return $this->remaining() > 0;
    }

    /** Seconds until sudo mode ends, or 0 when locked. */
    public function remaining(): int
    {
        $grant = $this->session()->get(self::GRANT);

        if (
            is_array($grant) === false ||
            ($grant['user'] ?? null) !== $this->user->id() ||
            is_int($grant['expires'] ?? null) === false
        ) {
            return 0;
        }

        // Activity moves `expires`. The limit follows the verification alone.
        return max(0, min($grant['expires'], $this->limit($grant) ?? $grant['expires']) - time());
    }

    /**
     * Strict scopes that this session holds, such as `area:banking`. They
     * end with sudo mode and when the tab leaves them.
     *
     * @return list<string>
     */
    public function scopes(): array
    {
        if ($this->unlocked() === false) {
            return [];
        }

        $scopes = $this->session()->get(self::GRANT)['scopes'] ?? [];

        return is_array($scopes) ? array_values(array_filter($scopes, is_string(...))) : [];
    }

    /**
     * Whether the session is in sudo mode and holds all the strict scopes.
     *
     * @param list<string> $scopes
     */
    public function allows(array $scopes = []): bool
    {
        if ($this->unlocked() === false) {
            return false;
        }

        return array_diff($scopes, $this->scopes()) === [];
    }

    /**
     * Ends the strict unlock of the scopes. Sudo mode itself goes on.
     *
     * @param list<string> $scopes
     */
    public function forget(array $scopes): void
    {
        $session = $this->session();
        $grant = $session->get(self::GRANT);
        $held = $this->scopes();
        $kept = array_values(array_diff($held, $scopes));

        if (is_array($grant) && $kept !== $held) {
            $grant['scopes'] = $kept;
            $session->set(self::GRANT, $grant);
        }
    }

    /**
     * Public state for the Panel. Contains no secrets.
     *
     * `endsIn` are the seconds until sudo mode ends whatever the activity,
     * or null while locked or without a `duration`.
     *
     * @return array{unlocked: bool, expiresIn: int, endsIn: int|null, timeout: int, methods: list<string>, menu: bool, scopes: list<string>}
     */
    public function state(): array
    {
        $grant = $this->session()->get(self::GRANT);
        $limit = $this->unlocked() && is_array($grant) ? $this->limit($grant) : null;

        return [
            'unlocked' => $this->unlocked(),
            'expiresIn' => $this->remaining(),
            'endsIn' => $limit !== null ? max(0, $limit - time()) : null,
            'timeout' => $this->timeout(),
            'methods' => $this->methods(),
            'menu' => $this->kirby->option('grommasdietz.sudo.menu', true) !== false,
            'scopes' => $this->scopes(),
        ];
    }

    /** Extends sudo mode after activity, up to `duration()`. A locked session stays locked. */
    public function touch(): void
    {
        $session = $this->session();
        $grant = $session->get(self::GRANT);

        if ($this->unlocked() && is_array($grant)) {
            $grant['expires'] = time() + $this->timeout();
            $session->set(self::GRANT, $grant);
        }
    }

    /**
     * Ends sudo mode and drops a started verification.
     *
     * @param 'manual'|'timeout'|'logout' $reason
     */
    public function lock(string $reason = 'manual'): void
    {
        $session = $this->session();
        $wasUnlocked = $this->unlocked();
        $grant = $session->get(self::GRANT);
        if ($reason === 'timeout' && ($wasUnlocked || ($grant['user'] ?? null) !== $this->user->id())) {
            return;
        }

        $session->remove(self::GRANT);
        $session->remove(self::PENDING);

        if ($wasUnlocked || $reason === 'timeout') {
            $this->kirby->trigger('grommasdietz.sudo.lock:after', [
                'user' => $this->user,
                'reason' => $reason,
            ]);
        }
    }

    /**
     * Starts a verification and returns what the browser needs,
     * such as the passkey request options. Never returns secrets.
     *
     * @return array{method: string, publicKey?: mixed}
     * @throws VerificationException
     */
    public function begin(string $method): array
    {
        $method = $this->ensureMethod($method);
        $session = $this->session();
        $session->remove(self::PENDING);

        if ($method === 'password') {
            return ['method' => $method];
        }

        $limits = $this->kirby->auth()->limits();

        try {
            $limits->ensure($this->user->email());
        } catch (RateLimitException $exception) {
            throw VerificationException::rateLimited($exception);
        }

        // Like Kirby's login, every sent code counts against the rate limit.
        if ($method === 'email') {
            $limits->track($this->user->email(), triggerHook: false);
        }

        $challenge = $this->challenge($method);
        $pending = $challenge->create() ?? new Pending();

        $session->set(self::PENDING, [
            ...$pending->toArray(),
            'user' => $this->user->id(),
            'method' => $method,
            'expires' => time() + $challenge->timeout(),
        ]);

        $result = ['method' => $method];

        if ($method === 'webauthn') {
            $result['publicKey'] = $pending->public();
        }

        return $result;
    }

    /**
     * Verifies the input and enters sudo mode. The verification also
     * unlocks the strict scopes it was made for, such as the scopes of the
     * view that asked for it. A session in sudo mode verifies again to add
     * a strict scope.
     *
     * @param list<string> $scopes
     * @throws VerificationException
     */
    public function unlock(
        string $method,
        #[SensitiveParameter]
        mixed $input = null,
        array $scopes = [],
    ): void {
        $method = $this->ensureMethod($method);
        $email = $this->user->email();
        $limits = $this->kirby->auth()->limits();

        try {
            $limits->ensure($email);
        } catch (RateLimitException $exception) {
            throw VerificationException::rateLimited($exception);
        }

        if ($method === 'password') {
            try {
                $this->user->validatePassword(is_string($input) ? $input : null);
            } catch (Throwable $exception) {
                // Like Kirby's own password confirmation: a failed attempt counts
                // against the shared rate limit but is not a failed login.
                $limits->track($email, triggerHook: false);
                $this->failed($method);

                // Never pass Kirby's 401 on: the Panel would sign the user out.
                throw VerificationException::failed($exception);
            }

            $this->grant($method, $scopes);

            return;
        }

        $session = $this->session();
        $stored = $session->get(self::PENDING);

        if (
            is_array($stored) === false ||
            ($stored['user'] ?? null) !== $this->user->id() ||
            ($stored['method'] ?? null) !== $method ||
            is_int($stored['expires'] ?? null) === false ||
            $stored['expires'] < time()
        ) {
            $session->remove(self::PENDING);
            throw VerificationException::expired();
        }

        try {
            // Like Kirby's own challenge flow: a single-use passkey nonce is
            // dropped after a failed attempt, a code stays valid for retries.
            $this->challenge($method)->attempt(
                input: $input,
                pending: Pending::from($stored),
                invalidate: static fn () => $session->remove(self::PENDING),
            );
        } catch (Throwable $exception) {
            $limits->track($email, triggerHook: false);
            $this->failed($method);
            throw VerificationException::failed($exception);
        }

        // A completed verification is consumed and cannot be replayed.
        $session->remove(self::PENDING);
        $this->grant($method, $scopes);
    }

    /** @param list<string> $scopes */
    private function grant(string $method, array $scopes): void
    {
        // Other tabs of the session keep the strict scopes they hold.
        $held = $this->scopes();

        $this->session()->set(self::GRANT, [
            'user' => $this->user->id(),
            'method' => $method,
            'verifiedAt' => time(),
            'expires' => time() + $this->timeout(),
            'scopes' => array_values(array_unique([...$held, ...array_filter($scopes, is_string(...))])),
        ]);

        $this->kirby->trigger('grommasdietz.sudo.unlock:after', [
            'user' => $this->user,
            'method' => $method,
        ]);
    }

    /**
     * When sudo mode ends whatever the activity, or null without a limit. A
     * grant without a verification time has already reached it.
     *
     * @param array<array-key, mixed> $grant
     */
    private function limit(array $grant): int|null
    {
        $duration = $this->duration();

        if ($duration === false) {
            return null;
        }

        return is_int($grant['verifiedAt'] ?? null) ? $grant['verifiedAt'] + $duration : 0;
    }

    private function failed(string $method): void
    {
        $this->kirby->trigger('grommasdietz.sudo.unlock:failed', [
            'user' => $this->user,
            'method' => $method,
        ]);
    }

    private function challenge(string $method): Challenge
    {
        return $this->kirby->auth()->challenges()->get(
            type: $method,
            user: $this->user,
            mode: '2fa',
        );
    }

    /** @return list<string> */
    private function enabledChallenges(): array
    {
        try {
            return $this->kirby->auth()->challenges()->enabled();
        } catch (Throwable) {
            return [];
        }
    }

    /** @throws VerificationException */
    private function ensureMethod(string $method): string
    {
        $method = strtolower(trim($method));

        if (in_array($method, $this->methods(), true) === false) {
            throw VerificationException::unavailable();
        }

        return $method;
    }

    private function session(): Session
    {
        return $this->kirby->auth()->session();
    }
}
