<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Guard;

use Closure;
use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Scope;
use GrommasDietz\Sudo\Sudo;
use Kirby\Api\Api;
use Kirby\Cms\App;
use Kirby\Cms\Language;
use Kirby\Cms\ModelWithContent;
use Kirby\Form\Fields;
use Throwable;

/**
 * Guards REST API routes.
 *
 * The plugin registers an API authentication handler that runs Kirby's own
 * handler first and then these checks, after Kirby matched the route and
 * before its action runs. Kirby renders a refusal as a JSON error.
 *
 * - Paths that match the `api` option need sudo mode, and so do changes
 *   of a user's email address or password.
 * - Every route of a protected model needs sudo mode.
 * - Field routes of a protected field need sudo mode.
 * - Saving or publishing changes needs sudo mode when the input changes a
 *   protected field. Changes to other fields stay possible.
 * - Strict models and fields also need their own unlock, which the Panel
 *   view of the model holds.
 */
final class ApiGuard
{
    /** Kirby's API authentication, followed by the sudo checks. */
    public static function authentication(): Closure
    {
        return function (): mixed {
            /** @var Api $this */
            $kirby = $this->kirby();

            /**
             * Kirby's own handler, so that its checks stay current.
             * @var Closure $core
             * @psalm-suppress UnresolvableInclude
             */
            $core = include (string) $kirby->root('kirby') . '/config/api/authentication.php';
            $user = $core->call($this);

            ApiGuard::check($this);

            return $user;
        };
    }

    /** @throws SudoRequiredException */
    public static function check(Api $api): void
    {
        $kirby = $api->kirby();
        $path = self::path($kirby);

        // Server code that calls the API outside of an API request is trusted.
        if ($path === null) {
            return;
        }

        // Sudo mode itself and Kirby's own sign-in routes stay reachable.
        if ($path === 'sudo' || str_starts_with($path, 'sudo/') || $path === 'auth' || str_starts_with($path, 'auth/')) {
            return;
        }

        // Code that impersonates acts on its own behalf.
        if (self::impersonated($kirby)) {
            return;
        }

        $required = self::required($api, $kirby, $path);

        if ($required === null) {
            return;
        }

        $sudo = Sudo::current();

        // Basic auth has no session and cannot hold sudo mode.
        if ($sudo === null || $sudo->allows($required) === false) {
            throw new SudoRequiredException();
        }

        $sudo->touch();
    }

    /**
     * The strict scopes that the request needs on top of sudo mode, or null
     * when it needs no sudo mode.
     *
     * @return list<string>|null
     */
    private static function required(Api $api, App $kirby, string $path): ?array
    {
        $protection = Protection::for($kirby);

        if ($protection->api($path) || $protection->credentials($path)) {
            return [];
        }

        $target = Protection::target($path);

        if ($target === null) {
            return null;
        }

        if ($protection->protects($target)) {
            return $protection->required($target);
        }

        if (
            $api->requestMethod() === 'POST'
            && in_array($target['rest'], ['changes/save', 'changes/publish'], true)
        ) {
            $model = $target['model'];
            $fields = $protection->fields($model);
            $input = $kirby->request()->get();
            $changed = $fields !== [] ? self::changed($model, $fields, is_array($input) ? $input : []) : [];

            if ($changed === []) {
                return null;
            }

            return array_intersect($changed, $protection->strictFields($model)) !== []
                ? [Scope::model($model)]
                : [];
        }

        return null;
    }

    /**
     * Whether the input changes a protected field, compared like Kirby's
     * own changes controller: against the changes version if there is one,
     * otherwise against the latest version, as stored values.
     *
     * @param list<string> $fields
     * @param array<array-key, mixed> $input
     */
    public static function changes(ModelWithContent $model, array $fields, array $input): bool
    {
        return self::changed($model, $fields, $input) !== [];
    }

    /**
     * The fields that the input changes, compared like `changes()`.
     *
     * @param list<string> $fields
     * @param array<array-key, mixed> $input
     * @return list<string>
     */
    public static function changed(ModelWithContent $model, array $fields, array $input): array
    {
        $submitted = array_values(array_intersect(
            array_map(static fn (int|string $key): string => strtolower((string) $key), array_keys($input)),
            $fields,
        ));

        if ($submitted === []) {
            return [];
        }

        try {
            $language = Language::ensure('current');
            $latest = $model->version('latest');
            $changes = $model->version('changes');

            $changed = $changes->read($language) ?? [];
            unset($changed['lock']);

            $source = $changed === [] ? $latest : $changes;
            $content = $source->content($language)->toArray();

            $before = Fields::for($model, $language)->fill(input: $content)->toStoredValues();
            $after = Fields::for($model, $language)->fill(input: $content)->submit(input: $input)->toStoredValues();
        } catch (Throwable) {
            // Input that cannot be compared is treated as a change.
            return $submitted;
        }

        return array_values(array_filter(
            $submitted,
            static fn (string $name): bool => ($before[$name] ?? null) !== ($after[$name] ?? null),
        ));
    }

    /**
     * The path of the current API request, relative to the API slug, as
     * Kirby's router sees it. Null outside of an API request.
     */
    public static function path(App $kirby): ?string
    {
        $slug = trim((string) $kirby->option('api.slug', 'api'), '/');
        $path = trim($kirby->path(), '/');

        if ($path === $slug) {
            return '';
        }

        if (str_starts_with($path, $slug . '/') === false) {
            return null;
        }

        return trim(substr($path, strlen($slug) + 1), '/');
    }

    private static function impersonated(App $kirby): bool
    {
        try {
            return $kirby->auth()->type() === 'impersonate';
        } catch (Throwable) {
            return false;
        }
    }
}
