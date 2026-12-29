<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo;

use Kirby\Cms\File;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Cms\User;

/**
 * Names of strict scopes.
 *
 * A strict unlock holds the scopes it was given for: `area:banking` for a
 * Panel area, `page:projects/a` for a page and its files, `site`,
 * `user:abc` or `file:projects/a/b.pdf`. The names are not secret.
 */
final class Scope
{
    public static function area(string $id): string
    {
        return 'area:' . $id;
    }

    public static function model(ModelWithContent $model): string
    {
        return match (true) {
            $model instanceof Site => 'site',
            $model instanceof Page => 'page:' . $model->id(),
            $model instanceof User => 'user:' . $model->id(),
            $model instanceof File => 'file:' . $model->id(),
            default => 'model:' . (string)$model->id(),
        };
    }
}
