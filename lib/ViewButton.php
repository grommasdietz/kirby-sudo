<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo;

use Kirby\Cms\App;
use Kirby\Cms\ModelWithContent;
use Kirby\Panel\Ui\Button\ViewButtons;
use Kirby\Panel\Ui\View;
use Kirby\Toolkit\I18n;

/**
 * The `sudo` view button for pages, the site, users and files.
 *
 * A custom blueprint places it with `- sudo` in its `buttons` list. It offers to
 * unlock while a field of the view is locked, also when only a strict
 * unlock is missing. Otherwise it is not shown: the lock button in the
 * Panel menu shows the countdown and locks again. With the menu button
 * turned off, the view button locks instead.
 */
final class ViewButton
{
    /** Extend only Kirby's default model buttons. A custom list controls its own placement. */
    public static function addToDefaults(View $view): void
    {
        $buttons = $view->buttons;
        if ($buttons instanceof ViewButtons === false || is_array($buttons->buttons) === false) {
            return;
        }

        $model = $buttons->model;
        if (
            $model instanceof ModelWithContent &&
            $buttons->view !== null &&
            $model->blueprint()->buttons() === null &&
            $model->kirby()->option('panel.viewButtons.' . $buttons->view) === null
        ) {
            array_unshift($buttons->buttons, 'sudo');
        }
    }

    /** @return array<string, mixed>|null */
    public static function for(?ModelWithContent $model): ?array
    {
        $sudo = Sudo::current();

        if ($model === null || $sudo === null) {
            return null;
        }

        $protection = Protection::for(App::instance());

        // A protected model shows a locked view with its own unlock button.
        if ($protection->model($model) || $protection->fields($model) === []) {
            return null;
        }

        if ($sudo->unlocked() === false) {
            return self::button('unlock', strict: false);
        }

        $strict = $protection->strictFields($model) !== [];

        if ($strict && $sudo->allows([Scope::model($model)]) === false) {
            return self::button('unlock', strict: true);
        }

        if (App::instance()->option('grommasdietz.sudo.menu', true) === false) {
            return self::button('lock', strict: $strict);
        }

        return null;
    }

    /**
     * @param 'unlock'|'lock' $action
     * @return array<string, mixed>
     */
    private static function button(string $action, bool $strict): array
    {
        $unlock = $action === 'unlock';

        return [
            'component' => 'k-sudo-view-button',
            'action' => $action,
            'icon' => $unlock ? 'unlock' : 'lock',
            'strict' => $strict,
            'text' => I18n::translate($unlock ? 'grommasdietz.sudo.unlock' : 'grommasdietz.sudo.lock'),
            'theme' => $unlock ? null : 'notice',
        ];
    }
}
