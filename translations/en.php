<?php

declare(strict_types=1);

return [
    'grommasdietz.sudo' => 'Protected content',
    'grommasdietz.sudo.lock' => 'Lock',
    'grommasdietz.sudo.unlock' => 'Unlock',
    'grommasdietz.sudo.unlockWithPasskey' => 'Unlock with passkey',
    'grommasdietz.sudo.menu.locked' => 'Unlock protected content',
    'grommasdietz.sudo.menu.unlocked' => 'Lock now. Protected content locks itself after {duration} without activity.',
    'grommasdietz.sudo.text' => 'Confirm it is you to unlock protected content for {duration}. Activity in the Panel keeps it unlocked.',
    'grommasdietz.sudo.passkey.text' => 'Your browser asks for the passkey of this account, for example with your fingerprint or face.',
    'grommasdietz.sudo.passkey.unsupported' => 'This browser does not support passkeys. Choose another method.',
    'grommasdietz.sudo.noMethods' => 'Your account has no way to confirm it is you. Add a passkey, an authenticator app or a password in your account settings.',
    'grommasdietz.sudo.label.password' => 'Password',
    'grommasdietz.sudo.label.totp' => 'Code from your authenticator app',
    'grommasdietz.sudo.label.email' => 'Code from the email we sent you',
    'grommasdietz.sudo.label.code' => 'Code',
    'grommasdietz.sudo.method.webauthn' => 'Use passkey',
    'grommasdietz.sudo.method.totp' => 'Use authenticator app',
    'grommasdietz.sudo.method.email' => 'Send email code',
    'grommasdietz.sudo.method.password' => 'Use password',
    'grommasdietz.sudo.method.other' => 'Use another method',
    'grommasdietz.sudo.view.title' => 'Protected content',
    'grommasdietz.sudo.view.text' => 'Confirm it is you to open this.',
    'grommasdietz.sudo.field.text' => 'Protected. Unlock to view and edit.',
    'grommasdietz.sudo.notification.unlocked' => 'Unlocked for {duration}',
    'grommasdietz.sudo.notification.locked' => 'Protected content is locked',
    'grommasdietz.sudo.notification.timeout' => 'Protected content was locked after inactivity',

    'error.grommasdietz.sudo.required' => 'Confirm it is you to continue. Unlock protected content and try again.',
    'error.grommasdietz.sudo.failed' => 'The verification failed. Try again.',
    'error.grommasdietz.sudo.expired' => 'The verification expired. Start again.',
    'error.grommasdietz.sudo.unavailable' => 'This verification method is not available for your account.',
    'error.grommasdietz.sudo.rateLimited' => 'Too many attempts. Wait a moment and try again.',
    'error.grommasdietz.sudo.session' => 'Unlocking needs a Panel session.',
];
