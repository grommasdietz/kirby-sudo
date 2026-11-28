<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Guard;

use Closure;
use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Sudo;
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
 * reload them when sudo mode starts or ends.
 */
final class PanelGuard
{
    /** @var array<string, string> */
    private const array PREFIXES = [
        'dialog' => 'dialogs/',
        'drawer' => 'drawers/',
        'dropdown' => 'dropdowns/',
        'search' => 'search/',
    ];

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
        $relative = self::relative($full, $type);
        $target = Protection::target($relative);
        // Areas and credential routes are protected by their path alone.
        $byPath = $protection->area($area) || $protection->credentials($relative);
        $protected = $byPath || $protection->protects($target);

        $fields = [];

        if ($protected === false && $type === 'view' && $target !== null && $target['rest'] === '') {
            $fields = $protection->fields($target['model']);
        }

        if ($protected === false && $fields === []) {
            return $route;
        }

        if ($sudo->unlocked()) {
            if ($protected) {
                $sudo->touch();
            }

            return self::replace($route, $full, static fn (Closure $original): mixed => self::mark($original()));
        }

        if ($fields !== []) {
            return self::replace(
                $route,
                $full,
                static fn (Closure $original): mixed => self::mark(self::redact($original(), $fields)),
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
            ),
        );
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

    private static function relative(string $path, string $type): string
    {
        $prefix = self::PREFIXES[$type] ?? null;

        if ($prefix !== null && str_starts_with($path, $prefix)) {
            return substr($path, strlen($prefix));
        }

        return $path;
    }

    /** Marks a response whose content depends on sudo mode. */
    private static function mark(mixed $result): mixed
    {
        if ($result instanceof Component) {
            $result->attrs['sudo'] = true;

            return $result;
        }

        if (is_array($result) && is_string($result['component'] ?? null)) {
            /** @var array<array-key, mixed> $props */
            $props = is_array($result['props'] ?? null) ? $result['props'] : [];
            $props['sudo'] = true;
            $result['props'] = $props;
        }

        return $result;
    }

    /**
     * Removes protected values from a model view and shows a locked
     * placeholder in place of each protected field.
     *
     * @param list<string> $fields
     */
    public static function redact(mixed $result, array $fields): mixed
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
            $attrs['tab'] = self::lockFields($attrs['tab'], $fields);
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
     * @return array<array-key, mixed>
     */
    private static function lockFields(array $tab, array $fields): array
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
                    $tab['columns'][$index]['fields'][$name] = self::placeholder((string) $name, $props);
                }
            }
        }

        return $tab;
    }

    /**
     * Props of the field that stands in for a protected field.
     * It has no value and is never submitted.
     *
     * @param array<array-key, mixed> $props
     * @return array<string, mixed>
     */
    private static function placeholder(string $name, array $props): array
    {
        return array_filter([
            'name' => $name,
            'type' => 'sudo',
            'label' => $props['label'] ?? null,
            'width' => $props['width'] ?? '1/1',
            'when' => $props['when'] ?? null,
            'hidden' => ($props['hidden'] ?? false) === true,
            'saveable' => false,
            'sudo' => true,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @param (Closure(): mixed)|null $original */
    private static function locked(
        string $type,
        string $method,
        string $path,
        ?Closure $original,
        ?string $area,
    ): mixed {
        if ($type === 'view') {
            return self::lockedView($original, $area);
        }

        // A submission would lose its input in a new dialog. Kirby shows the
        // error in place, and the user unlocks and submits again.
        if (strtoupper($method) !== 'GET') {
            throw new SudoRequiredException();
        }

        return match ($type) {
            'dialog' => [
                'component' => 'k-sudo-dialog',
                'props' => ['retry' => ['dialog' => self::url($path)]],
            ],
            'drawer' => [
                'component' => 'k-sudo-drawer',
                'props' => ['retry' => ['drawer' => self::url($path)]],
            ],
            'dropdown' => [[
                'dialog' => 'sudo',
                'icon' => 'lock',
                'text' => I18n::translate('grommasdietz.sudo.unlock', 'Unlock'),
            ]],
            'search' => [],
            default => throw new SudoRequiredException(),
        };
    }

    /** @param (Closure(): mixed)|null $original */
    private static function lockedView(?Closure $original, ?string $area): View
    {
        $view = $original !== null ? $original() : null;

        if ($view instanceof View) {
            return new View(
                component: 'k-sudo-view',
                breadcrumb: $view->breadcrumb,
                search: $view->search,
                title: $view->title,
                sudo: true,
            );
        }

        $label = $area !== null ? App::instance()->panel()->areas()->get($area)?->label() : null;

        return new View(
            component: 'k-sudo-view',
            title: $label,
            sudo: true,
        );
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
