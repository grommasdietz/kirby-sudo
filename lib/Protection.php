<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Find;
use Kirby\Cms\ModelWithContent;
use Throwable;
use WeakMap;

/**
 * Decides what needs sudo mode.
 *
 * - Panel areas from the `areas` option, or areas that declare
 *   `'sudo' => true` in their own definition.
 * - Pages, the site, users and files whose blueprint sets `sudo: true`.
 *   Files also follow their parent.
 * - Fields that set `sudo: true` in a blueprint.
 * - API paths that match a pattern of the `api` option.
 */
final class Protection
{
    /** @var WeakMap<App, self>|null */
    private static ?WeakMap $instances = null;

    /** @var array<string, bool> */
    private array $declared = [];

    private function __construct(
        private readonly App $kirby,
    ) {
    }

    public static function for(App $kirby): self
    {
        self::$instances ??= new WeakMap();

        return self::$instances[$kirby] ??= new self($kirby);
    }

    public function area(?string $id): bool
    {
        if ($id === null || $id === '' || $id === 'sudo') {
            return false;
        }

        $configured = $this->configuredAreas();

        if (array_key_exists($id, $configured)) {
            return $configured[$id];
        }

        return $this->declared[$id] ??= $this->declaredByArea($id);
    }

    public function model(ModelWithContent $model): bool
    {
        try {
            // Blueprints return any top-level key through `__call()`.
            /** @psalm-suppress UndefinedMagicMethod */
            if ($model->blueprint()->sudo() === true) {
                return true;
            }
        } catch (Throwable) {
            return false;
        }

        if ($model instanceof File) {
            return $this->model($model->parent());
        }

        return false;
    }

    /**
     * Names of the fields that need sudo mode, in lower case.
     * A protected model needs it for all fields, so none are listed.
     *
     * @return list<string>
     */
    public function fields(ModelWithContent $model): array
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
            if (is_array($props) === false || ($props['sudo'] ?? false) !== true) {
                continue;
            }

            $name = $props['name'] ?? $key;

            if (is_string($name) && $name !== '') {
                $names[] = strtolower($name);
            }
        }

        return array_values(array_unique($names));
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
    public static function target(string $path): ?array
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

    /**
     * Whether the target needs sudo mode for its model or, on a field
     * route, for its field.
     *
     * @param array{model: ModelWithContent, rest: string, field: string|null}|null $target
     */
    public function protects(?array $target): bool
    {
        if ($target === null) {
            return false;
        }

        if ($this->model($target['model'])) {
            return true;
        }

        return $target['field'] !== null
            && in_array($target['field'], $this->fields($target['model']), true);
    }

    /** @return array<string, bool> */
    private function configuredAreas(): array
    {
        $option = $this->kirby->option('grommasdietz.sudo.areas', []);
        $areas = [];

        foreach (is_array($option) ? $option : [$option] as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $areas[$value] = true;
            } elseif (is_string($key)) {
                $areas[$key] = $value === true;
            }
        }

        return $areas;
    }

    /** Plugins opt in with `'sudo' => true` in their area definition. */
    private function declaredByArea(string $id): bool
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

            if (is_array($definition) && ($definition['sudo'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }
}
