<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Guard;

use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Sudo;
use Kirby\Cms\ModelWithContent;
use Throwable;

/**
 * Guards content updates through Kirby's `*.update:before` hooks.
 *
 * Publishing changes and every other update runs through these hooks. A
 * locked session cannot change a protected field or any field of a protected
 * model. A session in sudo mode cannot change a strict field, or any field of
 * a strict model, until it unlocked that model's strict scope. Updates without a session user, such as CLI commands, scheduled
 * jobs and webhooks, and code that impersonates are not affected.
 */
final class ContentGuard
{
    /**
     * @param array<array-key, mixed> $strings
     * @throws SudoRequiredException
     */
    public static function update(ModelWithContent $model, array $strings, string|null $languageCode = null): void
    {
        $sudo = Sudo::current();

        if ($sudo === null) {
            return;
        }

        $kirby = $model->kirby();
        $protection = Protection::for($kirby);
        $scope = $protection->scope($model);

        // In sudo mode, only fields of a strict scope that is not unlocked are checked.
        if ($sudo->unlocked() && ($scope === null || $sudo->allows([$scope]))) {
            return;
        }

        try {
            if ($kirby->auth()->type() === 'impersonate') {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $all = $protection->model($model)
            ? array_map(static fn (int|string $key): string => (string)$key, array_keys($strings))
            : null;

        $names = match (true) {
            $sudo->unlocked() === false => $all ?? $protection->fields($model),
            $protection->strictModel($model) !== null => $all ?? [],
            default => $protection->strictFields($model),
        };

        if ($names === []) {
            return;
        }

        $stored = $model->content($languageCode)->toArray();

        foreach ($names as $name) {
            $name = strtolower($name);

            if (array_key_exists($name, $strings) === false) {
                continue;
            }

            if (self::string($strings[$name]) !== self::string($stored[$name] ?? null)) {
                throw new SudoRequiredException();
            }
        }
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
