<?php

declare(strict_types=1);

use GrommasDietz\Sudo\Sudo;
use Kirby\Cms\App;
use Kirby\Exception\PermissionException;

/**
 * Sudo mode for the current Panel session.
 *
 * The Panel reads the state, starts a verification, unlocks with the
 * result, extends sudo mode after activity and locks it again.
 */
$sudo = static function (): Sudo {
    return Sudo::current() ?? throw new PermissionException(
        key: 'grommasdietz.sudo.session',
        fallback: 'Sudo mode needs a Panel session.',
    );
};

$input = static function (string $key): mixed {
    $data = App::instance()->request()->data();

    return is_array($data) ? ($data[$key] ?? null) : null;
};

return [
    [
        'pattern' => 'sudo',
        'method' => 'GET',
        'action' => fn () => $sudo()->state(),
    ],
    [
        'pattern' => 'sudo/challenge',
        'method' => 'POST',
        'action' => function () use ($sudo, $input) {
            $session = $sudo();

            // Another tab of this session may have unlocked meanwhile.
            if ($session->unlocked()) {
                return ['state' => $session->state()];
            }

            $method = $input('method');

            return [
                'challenge' => $session->begin(is_string($method) ? $method : ''),
                'state' => $session->state(),
            ];
        },
    ],
    [
        'pattern' => 'sudo/unlock',
        'method' => 'POST',
        'action' => function () use ($sudo, $input) {
            $session = $sudo();

            if ($session->unlocked() === false) {
                $method = $input('method');
                $session->unlock(is_string($method) ? $method : '', $input('input'));
            }

            return $session->state();
        },
    ],
    [
        'pattern' => 'sudo/touch',
        'method' => 'POST',
        'action' => function () use ($sudo) {
            $session = $sudo();
            $session->touch();

            return $session->state();
        },
    ],
    [
        'pattern' => 'sudo/lock',
        'method' => 'POST',
        'action' => function () use ($sudo, $input) {
            $session = $sudo();
            $session->lock($input('reason') === 'timeout' ? 'timeout' : 'manual');

            return $session->state();
        },
    ],
];
