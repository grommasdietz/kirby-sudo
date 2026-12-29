<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Find;
use Kirby\Cms\ModelWithContent;
use Kirby\Http\Router;
use Throwable;
use WeakMap;

/**
 * Decides what needs sudo mode.
 *
 * - Panel areas from the `areas` option, from `'sudo'` in their entry of
 *   the `panel.menu` option, or areas that declare `'sudo'` in their own
 *   definition. An area needs sudo mode as a whole (`area`) or only for
 *   the values its plugin hides itself (`values`).
 * - Pages, the site, users and files whose blueprint sets `sudo: true`.
 *   Files also follow their parent.
 * - Fields that set `sudo: true` in a blueprint.
 * - API paths that match a pattern of the `api` option.
 *
 * Areas, models and fields can also be strict. A strict unlock belongs to
 * the area or model it was given for and ends when the tab leaves it.
 */
final class Protection
{
    /** The whole area needs sudo mode. */
    public const string AREA = 'area';

    /** The area's views stay open, and its plugin hides protected values itself. */
    public const string VALUES = 'values';

    /** The blueprint value that asks for a strict unlock. */
    public const string STRICT = 'strict';

    /** Panel paths of routes that are not views start with these prefixes. */
    public const array PREFIXES = [
        'dialog' => 'dialogs/',
        'drawer' => 'drawers/',
        'dropdown' => 'dropdowns/',
        'search' => 'search/',
    ];

    /** @var WeakMap<App, self>|null */
    private static WeakMap|null $instances = null;

    /** @var array<string, array{mode: self::AREA|self::VALUES, strict: bool}|null> */
    private array $declared = [];

    /** @var array<string, mixed>|null The `sudo` values of `panel.menu` entries by area ID. */
    private array|null $menu = null;
    private Router|null $router = null;

    private function __construct(
        private readonly App $kirby,
    ) {
    }

    public static function for(App $kirby): self
    {
        self::$instances ??= new WeakMap();

        return self::$instances[$kirby] ??= new self($kirby);
    }

    /** Whether the area needs sudo mode as a whole. */
    public function area(string|null $id): bool
    {
        return $this->mode($id) === self::AREA;
    }

    /**
     * How the area needs sudo mode: as a whole, only for its values, or not
     * at all. The site's `areas` option wins over its `panel.menu` option,
     * and both win over the area's own default.
     *
     * @return self::AREA|self::VALUES|null
     */
    public function mode(string|null $id): string|null
    {
        return $this->level($id)['mode'] ?? null;
    }

    /** Whether the area needs a strict unlock, which ends when the tab leaves it. */
    public function strict(string|null $id): bool
    {
        return ($this->level($id)['strict'] ?? false) === true;
    }

    public function model(ModelWithContent $model): bool
    {
        if (self::protecting($this->own($model))) {
            return true;
        }

        if ($model instanceof File) {
            return $this->model($model->parent());
        }

        return false;
    }

    /**
     * The scope of a model that needs a strict unlock as a whole, or null.
     * Files of a strict model belong to its scope.
     */
    public function strictModel(ModelWithContent $model): string|null
    {
        if ($this->own($model) === self::STRICT) {
            return Scope::model($model);
        }

        if ($model instanceof File && self::protecting($this->own($model)) === false) {
            return $this->strictModel($model->parent());
        }

        return null;
    }

    /**
     * The strict scope that a model's view belongs to: its own, when the
     * model or one of its fields is strict, or its parent's for a file.
     */
    public function scope(ModelWithContent $model): string|null
    {
        if ($this->model($model)) {
            return $this->strictModel($model);
        }

        return $this->strictFields($model) !== [] ? Scope::model($model) : null;
    }

    /**
     * Names of the fields that need sudo mode, in lower case.
     * A protected model needs it for all fields, so none are listed.
     *
     * @return list<string>
     */
    public function fields(ModelWithContent $model): array
    {
        return $this->fieldsWith($model, static fn (mixed $value): bool => self::protecting($value));
    }

    /**
     * Names of the fields that need a strict unlock, in lower case.
     *
     * @return list<string>
     */
    public function strictFields(ModelWithContent $model): array
    {
        return $this->fieldsWith($model, static fn (mixed $value): bool => $value === self::STRICT);
    }

    /**
     * Whether a Panel or API path manages sign-in credentials: the security
     * drawers that add passkeys or authenticator apps, and changes of the
     * email address or password. Otherwise, someone at an unlocked computer
     * could add their own passkey and then pass sudo mode with it.
     */
    public function credentials(string $path): bool
    {
        if ($this->kirby->option('grommasdietz.sudo.credentials', true) === false) {
            return false;
        }

        $pattern = '~^(account|users/[^/]+)/(security(/.*)?|changeEmail|changePassword|email|password)$~';

        return preg_match($pattern, trim($path, '/')) === 1;
    }

    /** Whether an API path, relative to the API slug, matches the `api` option. */
    public function api(string $path): bool
    {
        $path = trim($path, '/');
        $patterns = $this->kirby->option('grommasdietz.sudo.api', []);

        foreach (is_array($patterns) ? $patterns : [$patterns] as $pattern) {
            if (is_string($pattern) && $pattern !== '' && fnmatch(trim($pattern, '/'), $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolves the model of a Panel or API path such as `pages/a+b`,
     * `site/files/c.jpg`, `users/x` or `account`, and what follows it.
     *
     * @return array{model: ModelWithContent, rest: string, field: string|null}|null
     */
    public static function target(string $path): array|null
    {
        $path = trim($path, '/');
        $pattern = '~^(site|account|pages/[^/]+|users/[^/]+)(?:/files/([^/]+))?(?:/(.*))?$~';

        if (preg_match($pattern, $path, $matches) !== 1) {
            return null;
        }

        try {
            $model = ($matches[2] ?? '') !== ''
                ? Find::file($matches[1], $matches[2])
                : Find::parent($matches[1]);
        } catch (Throwable) {
            return null;
        }

        if ($model === null) {
            return null;
        }

        $rest = $matches[3] ?? '';
        $field = preg_match('~^fields/([^/]+)~', $rest, $parts) === 1
            ? strtolower(rawurldecode($parts[1]))
            : null;

        return ['model' => $model, 'rest' => $rest, 'field' => $field];
    }

    /** A Panel path without the prefix of its route type, such as `dialogs/`. */
    public static function relative(string $path, string $type): string
    {
        $prefix = self::PREFIXES[$type] ?? null;

        if ($prefix !== null && str_starts_with($path, $prefix)) {
            return substr($path, strlen($prefix));
        }

        return $path;
    }

    /**
     * Whether the target needs sudo mode for its model or, on a field
     * route, for its field.
     *
     * @param array{model: ModelWithContent, rest: string, field: string|null}|null $target
     */
    public function protects(array|null $target): bool
    {
        if ($target === null) {
            return false;
        }

        if ($this->model($target['model'])) {
            return true;
        }

        return $target['field'] !== null &&
            in_array($target['field'], $this->fields($target['model']), true);
    }

    /**
     * The strict scopes that the target needs, on top of sudo mode: its
     * model's when the model is strict, or on a field route, when the field
     * is strict.
     *
     * @param array{model: ModelWithContent, rest: string, field: string|null}|null $target
     * @return list<string>
     */
    public function required(array|null $target): array
    {
        if ($target === null) {
            return [];
        }

        $model = $target['model'];

        if ($this->model($model)) {
            $scope = $this->strictModel($model);

            return $scope !== null ? [$scope] : [];
        }

        if ($target['field'] !== null && in_array($target['field'], $this->strictFields($model), true)) {
            return [Scope::model($model)];
        }

        return [];
    }

    /**
     * The strict scopes that a Panel route belongs to: its area's and its
     * model's. Opening a view outside of a scope ends its unlock.
     *
     * @param array{model: ModelWithContent, rest: string, field: string|null}|null $target
     * @return list<string>
     */
    public function scopes(string|null $area, array|null $target): array
    {
        $scopes = [];

        if ($this->strict($area)) {
            $scopes[] = Scope::area((string)$area);
        }

        if ($target !== null && ($scope = $this->scope($target['model'])) !== null) {
            $scopes[] = $scope;
        }

        return $scopes;
    }

    /**
     * The strict scopes of a full Panel path such as `banking`,
     * `pages/a+b` or `dialogs/pages/a+b/changeTitle`. The Panel's own
     * routes tell the area of the path.
     *
     * @return list<string>
     */
    public function pathScopes(string $path): array
    {
        $path = trim(explode('?', $path, 2)[0], '/');

        if ($path === '') {
            return [];
        }

        try {
            $this->router ??= new Router($this->kirby->panel()->router()?->routes() ?? []);
            $attributes = $this->router->find($path, 'GET')->attributes();
        } catch (Throwable) {
            return [];
        }

        $type = is_string($attributes['type'] ?? null) ? $attributes['type'] : 'view';
        $area = is_string($attributes['area'] ?? null) ? $attributes['area'] : null;

        return $this->scopes($area, self::target(self::relative($path, $type)));
    }

    /**
     * @return array{mode: self::AREA|self::VALUES, strict: bool}|null
     */
    private function level(string|null $id): array|null
    {
        if ($id === null || $id === '' || $id === 'sudo') {
            return null;
        }

        $option = $this->kirby->option('grommasdietz.sudo.areas', []);
        $option = is_array($option) ? $option : [$option];

        if (array_key_exists($id, $option)) {
            return self::normalize($option[$id], $this->declared($id));
        }

        // A list such as `['users', 'system']` protects the listed areas in
        // their own default mode, and as a whole when they declare none.
        foreach ($option as $key => $value) {
            if (is_int($key) && $value === $id) {
                return $this->declared($id) ?? ['mode' => self::AREA, 'strict' => false];
            }
        }

        $menu = $this->menu();

        if (array_key_exists($id, $menu)) {
            // In the menu, `true` protects the area like a list entry of the option.
            return $menu[$id] === true
                ? $this->declared($id) ?? ['mode' => self::AREA, 'strict' => false]
                : self::normalize($menu[$id], $this->declared($id));
        }

        return $this->declared($id);
    }

    /**
     * The `sudo` values of the `panel.menu` option, such as
     * `'site' => ['label' => 'Overview', 'sudo' => true]`. Kirby passes
     * the entry on to the area's menu item and ignores the key.
     *
     * @return array<string, mixed>
     */
    private function menu(): array
    {
        if ($this->menu !== null) {
            return $this->menu;
        }

        $config = $this->kirby->option('panel.menu');

        // Like Kirby's own menu, a closure receives the App object.
        if ($config instanceof Closure) {
            try {
                $config = $config($this->kirby);
            } catch (Throwable) {
                $config = null;
            }
        }

        $entries = [];

        foreach (is_array($config) ? $config : [] as $id => $entry) {
            if (is_string($id) && is_array($entry) && array_key_exists('sudo', $entry)) {
                $entries[$id] = $entry['sudo'];
            }
        }

        return $this->menu = $entries;
    }

    /** @return array{mode: self::AREA|self::VALUES, strict: bool}|null */
    private function declared(string $id): array|null
    {
        if (array_key_exists($id, $this->declared) === false) {
            $this->declared[$id] = $this->declaredByArea($id);
        }

        return $this->declared[$id];
    }

    /**
     * `true` and `'area'` protect the whole area, `'values'` only its values.
     * `'strict'` keeps the area's own mode and asks for a strict unlock, like
     * `sudo: strict` in a blueprint. An array sets the mode and whether the
     * unlock is strict, such as `['mode' => 'values', 'strict' => true]`.
     * Keys it leaves out keep the area's own default. Anything else needs no
     * sudo mode.
     *
     * @param array{mode: self::AREA|self::VALUES, strict: bool}|null $default
     * @return array{mode: self::AREA|self::VALUES, strict: bool}|null
     */
    private static function normalize(mixed $value, array|null $default = null): array|null
    {
        if ($value === self::STRICT) {
            $value = ['strict' => true];
        }

        if (is_array($value)) {
            $mode = array_key_exists('mode', $value)
                ? self::modeOf($value['mode'])
                : ($default['mode'] ?? self::AREA);

            if ($mode === null) {
                return null;
            }

            return [
                'mode' => $mode,
                'strict' => array_key_exists('strict', $value)
                    ? $value['strict'] === true
                    : ($default['strict'] ?? false),
            ];
        }

        $mode = self::modeOf($value);

        return $mode !== null ? ['mode' => $mode, 'strict' => false] : null;
    }

    /** @return self::AREA|self::VALUES|null */
    private static function modeOf(mixed $value): string|null
    {
        return match ($value) {
            true, self::AREA => self::AREA,
            self::VALUES => self::VALUES,
            default => null,
        };
    }

    /**
     * Plugins opt in with `'sudo' => true`, `'area'`, `'values'`, `'strict'`
     * or an array with `mode` and `strict` in their area definition.
     *
     * @return array{mode: self::AREA|self::VALUES, strict: bool}|null
     */
    private function declaredByArea(string $id): array|null
    {
        $extensions = $this->kirby->extensions('areas');
        $definitions = is_array($extensions[$id] ?? null) ? $extensions[$id] : [];

        foreach ($definitions as $definition) {
            try {
                if ($definition instanceof Closure) {
                    $definition = $definition($this->kirby);
                }
            } catch (Throwable) {
                continue;
            }

            if (is_array($definition) && ($level = self::normalize($definition['sudo'] ?? null)) !== null) {
                return $level;
            }
        }

        return null;
    }

    /** The `sudo` value of the model's own blueprint. */
    private function own(ModelWithContent $model): mixed
    {
        try {
            // Blueprints return any top-level key through `__call()`.
            /** @psalm-suppress UndefinedMagicMethod */
            return $model->blueprint()->sudo();
        } catch (Throwable) {
            return null;
        }
    }

    /** Whether a blueprint value asks for sudo mode: `true` or `strict`. */
    private static function protecting(mixed $value): bool
    {
        return $value === true || $value === self::STRICT;
    }

    /**
     * @param Closure(mixed): bool $matches
     * @return list<string>
     */
    private function fieldsWith(ModelWithContent $model, Closure $matches): array
    {
        if ($this->model($model)) {
            return [];
        }

        try {
            $fields = $model->blueprint()->fields();
        } catch (Throwable) {
            return [];
        }

        $names = [];

        foreach ($fields as $key => $props) {
            if (is_array($props) === false || $matches($props['sudo'] ?? null) === false) {
                continue;
            }

            $name = $props['name'] ?? $key;

            if (is_string($name) && $name !== '') {
                $names[] = strtolower($name);
            }
        }

        return array_values(array_unique($names));
    }
}
