<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo;

use Kirby\Panel\Ui\Component;

/**
 * The lock button for the Panel menu.
 *
 * The plugin adds it above Log out. A custom `panel.menu` option can place
 * it elsewhere with `'sudo' => Sudo::menuButton()`. The fixed key tells the
 * Panel that the menu already contains it.
 */
final class MenuButton extends Component
{
    protected string|null $key = 'sudo';

    public function __construct()
    {
        parent::__construct(component: 'k-sudo-menu-button');
    }
}
