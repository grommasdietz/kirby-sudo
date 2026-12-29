<?php

declare(strict_types = 1);

use GrommasDietz\Sudo\Protection;
use GrommasDietz\Sudo\Sudo;
use Kirby\Cms\App;
use Kirby\Exception\PermissionException;

/**
 * Sudo mode for the current Panel session.
 *
 * The Panel reads the state, starts a verification, unlocks with the
 * result, extends sudo mode after activity and locks it again. A
 * verification names the Panel path it unlocks, so that it also unlocks
 * the strict scopes of that path. A lock that names a path ends only the
 * strict unlock of that path.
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

// The strict scopes of the Panel path that the verification is for.
$scopes = static function () use ($input): array {
    $path = $input('path');

    return is_string($path) ? Protection::for(App::instance())->pathScopes($path) : [];
};

return [
    [
        'pattern' => 'sudo',
        'method' => 'GET',
        // With `?path=`, also whether that Panel path needs no verification.
        'action' => function () use ($sudo, $input, $scopes) {
            $session = $sudo();
            $state = $session->state();

            if (is_string($input('path'))) {
                $state['allowed'] = $session->allows($scopes());
            }

            return $state;
        },
    ],
    [
        'pattern' => 'sudo/challenge',
        'method' => 'POST',
        'action' => function () use ($sudo, $input, $scopes) {
            $session = $sudo();

            // Another tab of this session may have unlocked meanwhile.
            if ($session->allows($scopes())) {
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
        'action' => function () use ($sudo, $input, $scopes) {
            $session = $sudo();
            $needed = $scopes();

            if ($session->allows($needed) === false) {
                $method = $input('method');
                $session->unlock(is_string($method) ? $method : '', $input('input'), $needed);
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
        // With `path`, ends only the strict unlock of that Panel path, and sudo mode goes on.
        'action' => function () use ($sudo, $input, $scopes) {
            $session = $sudo();

            if (is_string($input('path'))) {
                $session->forget($scopes());

                return $session->state();
            }

            $session->lock($input('reason') === 'timeout' ? 'timeout' : 'manual');

            return $session->state();
        },
    ],
];
