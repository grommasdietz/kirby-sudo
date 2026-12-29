<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo;

use Kirby\Cms\App;
use Kirby\Cms\ModelWithContent;
use Kirby\Panel\Ui\Button\ViewButtons;
use Kirby\Panel\Ui\View;

/**
 * The `sudo` view button.
 *
 * Every view that needs sudo mode shows it in its header: Unlock while the
 * view is locked, also when only its strict unlock is missing. Once a strict
 * view is open, Lock ends only the view's own unlock. Other views hide it
 * once open, and the lock button in the Panel menu locks sudo mode. Without
 * the menu button, they offer Lock, which locks sudo mode.
 *
 * Kirby Sudo adds it to Kirby's default buttons of the views it protects.
 * A custom blueprint or `panel.viewButtons` list places it with `- sudo`.
 * The Panel adds it to the header of any other protected view, such as a
 * plugin view. On a view that needs no sudo mode, it shows nothing.
 */
final class ViewButton
{
    /** Extend only Kirby's default buttons. A custom list controls its own placement. */
    public static function addToDefaults(View $view): void
    {
        $buttons = $view->buttons;
        if ($buttons instanceof ViewButtons === false || is_array($buttons->buttons) === false || $buttons->view === null) {
            return;
        }

        $kirby = App::instance();
        $model = $buttons->model;

        if ($kirby->option('panel.viewButtons.' . $buttons->view) !== null) {
            return;
        }

        if ($model instanceof ModelWithContent && $model->blueprint()->buttons() !== null) {
            return;
        }

        if (in_array('sudo', $buttons->buttons, true) === false) {
            array_unshift($buttons->buttons, 'sudo');
        }
    }

    /**
     * The button for a view in a Panel session. The Panel decides what it
     * shows from the view's `sudo` and `sudoScopes` props and the session.
     *
     * @return array<string, mixed>|null
     */
    public static function for(ModelWithContent|null $model = null): array|null
    {
        return Sudo::current() !== null ? ['component' => 'k-sudo-view-button'] : null;
    }
}
