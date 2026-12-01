<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Guard;

use Closure;
use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Scope;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\ViewButton;
use Kirby\Cms\App;
use Kirby\Http\Route;
use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\View;
use Kirby\Toolkit\I18n;

/**
 * Guards Panel routes through Kirby's `panel.route:before` hook.
 *
 * A protected route keeps its pattern and attributes. Only its action is
 * wrapped: in a locked session it answers with a locked view, dialog, drawer
 * or dropdown instead, and a view with protected fields loses their values.
 * Responses that depend on sudo mode carry a `sudo` prop, so the Panel can
 * reload them when sudo mode starts or ends. Views of a strict scope also
 * carry `sudoScopes`, so that their header button knows what unlocks them.
 *
 * In `values` mode, an area's views stay open for its plugin to hide its
 * values, and the area's other routes are guarded like in `area` mode.
 * Strict areas, models and fields also need their own unlock, which ends
 * when a view request enters or leaves them.
 */
final class PanelGuard
{
    public static function route(Route $route, ?string $path, string $method): Route
    {
        $attributes = $route->attributes();

        if (($attributes['auth'] ?? true) === false) {
            return $route;
        }

        $type = is_string($attributes['type'] ?? null) ? $attributes['type'] : 'view';
        $area = is_string($attributes['area'] ?? null) ? $attributes['area'] : null;
        $sudo = Sudo::current();

        if ($area === 'sudo' || $sudo === null) {
            return $route;
        }

        $kirby = App::instance();
        $protection = Protection::for($kirby);
        $full = trim((string) $path, '/');
        $relative = Protection::relative($full, $type);
        $target = Protection::target($relative);
        $view = $type === 'view' && strtoupper($method) === 'GET';
        // The strict scopes of the view, which its header button unlocks or locks.
        $scopes = $view ? $protection->scopes($area, $target) : [];

        if ($view) {
            self::navigate($sudo, $protection, $kirby, $scopes);
        }

        $mode = $protection->mode($area);
        // In `values` mode, only the area's views stay open for its plugin.
        $byArea = $mode === Protection::AREA || ($mode === Protection::VALUES && $type !== 'view');
        // Areas and credential routes are protected by their path alone.
        $byPath = $byArea || $protection->credentials($relative);
        $protected = $byPath || $protection->protects($target);

        $required = $protection->required($target);

        if ($byArea && $protection->strict($area)) {
            $required[] = Scope::area((string) $area);
        }

        $fields = [];

        if ($protected === false && $type === 'view' && $target !== null && $target['rest'] === '') {
            $fields = $protection->fields($target['model']);
        }

        if ($protected === false && $fields === []) {
            if ($view && $mode === Protection::VALUES) {
                return self::replace($route, $full, static fn (Closure $original): mixed => self::mark($original(), $scopes));
            }

            return $route;
        }

        if ($protected && $sudo->allows($required)) {
            $sudo->touch();

            return self::replace($route, $full, static fn (Closure $original): mixed => self::mark($original(), $scopes));
        }

        if ($protected === false && $target !== null) {
            $model = $target['model'];
            $strictFields = $protection->strictFields($model);
            $locked = $fields;
            if ($sudo->unlocked()) {
                $locked = $sudo->allows([Scope::model($model)]) ? [] : $strictFields;
            }

            return self::replace(
                $route,
                $full,
                static function (Closure $original) use ($locked, $sudo, $strictFields, $scopes): mixed {
                    $view = $original();

                    return self::mark(
                        $locked === [] ? $view : self::redact($view, $locked, $sudo->unlocked(), $strictFields),
                        $scopes,
                    );
                },
            );
        }

        return self::replace(
            $route,
            $full,
            static fn (Closure $original): mixed => self::locked(
                type: $type,
                method: $method,
                path: $relative,
                // A model view lends its title and breadcrumb to the locked view.
                // An area view may load remote data and is not called.
                original: $byPath ? null : $original,
                area: $area,
                full: $full,
                // In sudo mode, only a strict unlock is missing.
                strict: $sudo->unlocked(),
                scopes: $scopes,
            ),
        );
    }

    /**
     * A view request that enters or leaves a strict scope ends its unlock.
     *
     * The Panel sends the view of the tab that asks with every request. A
     * scope that this view and the requested one both belong to, such as
     * two views of a strict area or a reload, stays unlocked. A scope that
     * neither belongs to was unlocked in another tab and stays as well. A
     * reload of the browser, a new tab or a bookmark has no such view, so
     * it enters the scope again.
     *
     * @param list<string> $to The strict scopes of the requested view.
     */
    private static function navigate(Sudo $sudo, Protection $protection, App $kirby, array $to): void
    {
        $held = $sudo->scopes();

        if ($held === []) {
            return;
        }

        $from = $protection->pathScopes($kirby->panel()->referrer());
        $ended = array_values(array_filter(
            $held,
            static fn (string $scope): bool => in_array($scope, $from, true) !== in_array($scope, $to, true),
        ));

        if ($ended !== []) {
            $sudo->forget($ended);
        }
    }

    /**
     * Wraps the route action. The replacement keeps the pattern, method,
     * attributes and arguments of the original route.
     *
     * @param Closure(Closure(): mixed): mixed $handler
     */
    private static function replace(Route $route, string $path, Closure $handler): Route
    {
        $original = static fn (): mixed => $route->action()->call($route, ...$route->arguments());

        // Kirby binds route actions to their route, so this cannot be static.
        $replacement = new Route(
            $route->pattern(),
            $route->method(),
            function () use ($handler, $original): mixed {
                return $handler($original);
            },
            $route->attributes(),
        );

        $replacement->parse($route->pattern(), $path);

        return $replacement;
    }

    /**
     * Marks a response whose content depends on sudo mode. A view of a
     * strict scope also names its scopes. Kirby's own views get the view
     * button among their default buttons.
     *
     * @param list<string> $scopes
     */
    private static function mark(mixed $result, array $scopes = []): mixed
    {
        if ($result instanceof Component) {
            $result->attrs['sudo'] = true;

            if ($scopes !== []) {
                $result->attrs['sudoScopes'] = $scopes;
            }

            if ($result instanceof View) {
                ViewButton::addToDefaults($result);
            }

            return $result;
        }

        if (is_array($result) && is_string($result['component'] ?? null)) {
            /** @var array<array-key, mixed> $props */
            $props = is_array($result['props'] ?? null) ? $result['props'] : [];
            $props['sudo'] = true;

            if ($scopes !== []) {
                $props['sudoScopes'] = $scopes;
            }

            $result['props'] = $props;
        }

        return $result;
    }

    /**
     * Removes protected values from a model view and shows a locked
     * placeholder in place of each protected field.
     *
     * @param list<string> $fields
     * @param list<string> $strictFields
     * @param bool $strict Whether the session is in sudo mode and only a strict unlock is missing.
     */
    public static function redact(mixed $result, array $fields, bool $strict = false, array $strictFields = []): mixed
    {
        if ($result instanceof Component === false) {
            return $result;
        }

        $attrs = $result->attrs;

        if (is_array($attrs['versions'] ?? null)) {
            foreach ($attrs['versions'] as $version => $values) {
                $attrs['versions'][$version] = self::without($values, $fields);
            }
        }

        if (is_array($attrs['tab'] ?? null)) {
            $attrs['tab'] = self::lockFields($attrs['tab'], $fields, $strict, $strictFields);
        }

        $result->attrs = $attrs;

        return $result;
    }

    /** @param list<string> $fields */
    private static function without(mixed $values, array $fields): mixed
    {
        $object = is_object($values);
        $array = $object ? get_object_vars($values) : $values;

        if (is_array($array) === false) {
            return $values;
        }

        foreach (array_keys($array) as $key) {
            if (in_array(strtolower((string) $key), $fields, true)) {
                unset($array[$key]);
            }
        }

        return $object ? (object) $array : $array;
    }

    /**
     * @param array<array-key, mixed> $tab
     * @param list<string> $fields
     * @param list<string> $strictFields
     * @return array<array-key, mixed>
     */
    private static function lockFields(array $tab, array $fields, bool $strict, array $strictFields): array
    {
        if (is_array($tab['columns'] ?? null) === false) {
            return $tab;
        }

        foreach ($tab['columns'] as $index => $column) {
            if (is_array($column) === false || is_array($column['fields'] ?? null) === false) {
                continue;
            }

            foreach ($column['fields'] as $name => $props) {
                if (in_array(strtolower((string) $name), $fields, true) && is_array($props)) {
                    $tab['columns'][$index]['fields'][$name] = self::placeholder(
                        (string) $name,
                        $props,
                        $strict,
                        in_array(strtolower((string) $name), $strictFields, true),
                    );
                }
            }
        }

        return $tab;
    }

    /**
     * Props of the field that stands in for a protected field.
     * It has no value and is never submitted. Plugins use `Sudo::placeholder()`.
     *
     * @param array<array-key, mixed> $props
     * @param bool $strict Whether the session is in sudo mode and only a strict unlock is missing.
     * @return array<string, mixed>
     */
    public static function placeholder(string $name, array $props, bool $strict, bool $strictField): array
    {
        return array_filter([
            'name' => $name,
            'type' => 'sudo',
            'label' => $props['label'] ?? null,
            'width' => $props['width'] ?? '1/1',
            'when' => $props['when'] ?? null,
            'hidden' => ($props['hidden'] ?? false) === true,
            'saveable' => false,
            'strict' => $strict ?: null,
            'strictField' => $strictField ?: null,
            'collection' => in_array($props['type'] ?? null, ['blocks', 'entries', 'files', 'layout', 'pages', 'structure', 'users'], true) ?: null,
            'sudo' => true,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param (Closure(): mixed)|null $original
     * @param list<string> $scopes
     */
    private static function locked(
        string $type,
        string $method,
        string $path,
        ?Closure $original,
        ?string $area,
        string $full,
        bool $strict,
        array $scopes,
    ): mixed {
        if ($type === 'view') {
            return self::lockedView($original, $area, $strict, $scopes);
        }

        // A submission would lose its input in a new dialog. Kirby shows the
        // error in place, and the user unlocks and submits again.
        if (strtoupper($method) !== 'GET') {
            throw new SudoRequiredException();
        }

        return match ($type) {
            'dialog' => [
                'component' => 'k-sudo-dialog',
                'props' => array_filter(['retry' => ['dialog' => self::url($path)], 'strict' => $strict ?: null]),
            ],
            'drawer' => [
                'component' => 'k-sudo-drawer',
                'props' => array_filter(['retry' => ['drawer' => self::url($path)], 'strict' => $strict ?: null]),
            ],
            // The unlock dialog verifies for the dropdown's path, which
            // matters when the dropdown belongs to a strict scope.
            'dropdown' => [[
                'dialog' => 'sudo?' . http_build_query(['path' => $full]),
                'icon' => 'unlock',
                'text' => I18n::translate('grommasdietz.sudo.unlock', 'Unlock'),
            ]],
            'search' => [],
            default => throw new SudoRequiredException(),
        };
    }

    /**
     * @param (Closure(): mixed)|null $original
     * @param list<string> $scopes
     */
    private static function lockedView(?Closure $original, ?string $area, bool $strict, array $scopes): View
    {
        $view = $original !== null ? $original() : null;

        if ($view instanceof View) {
            $locked = new View(
                component: 'k-sudo-view',
                breadcrumb: $view->breadcrumb,
                search: $view->search,
                title: $view->title,
                strict: $strict,
            );
        } else {
            $label = $area !== null ? App::instance()->panel()->areas()->get($area)?->label() : null;

            $locked = new View(
                component: 'k-sudo-view',
                title: $label,
                strict: $strict,
            );
        }

        /** @var View */
        return self::mark($locked, $scopes);
    }

    /** The Panel path to open again after unlocking, with its query. */
    private static function url(string $path): string
    {
        $query = array_filter(
            App::instance()->request()->query()->toArray(),
            static fn (mixed $key): bool => is_string($key) && str_starts_with($key, '_') === false,
            ARRAY_FILTER_USE_KEY,
        );

        return $query === [] ? $path : $path . '?' . http_build_query($query);
    }
}
