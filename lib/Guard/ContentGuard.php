<?php

declare(strict_types=1);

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
 * model. Updates without a session user, such as CLI commands, scheduled
 * jobs and webhooks, and code that impersonates are not affected.
 */
final class ContentGuard
{
    /**
     * @param array<array-key, mixed> $strings
     * @throws SudoRequiredException
     */
    public static function update(ModelWithContent $model, array $strings, ?string $languageCode = null): void
    {
        $sudo = Sudo::current();

        if ($sudo === null || $sudo->unlocked()) {
            return;
        }

        $kirby = $model->kirby();

        try {
            if ($kirby->auth()->type() === 'impersonate') {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $protection = Protection::for($kirby);
        $names = $protection->model($model)
            ? array_map(static fn (int|string $key): string => (string) $key, array_keys($strings))
            : $protection->fields($model);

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
        return is_scalar($value) ? (string) $value : '';
    }
}
