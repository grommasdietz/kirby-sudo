<?php

declare(strict_types=1);

return [
    'grommasdietz.sudo' => 'Geschützte Inhalte',
    'grommasdietz.sudo.lock' => 'Sperren',
    'grommasdietz.sudo.unlock' => 'Entsperren',
    'grommasdietz.sudo.unlockWithPasskey' => 'Mit Passkey entsperren',
    'grommasdietz.sudo.menu.locked' => 'Geschützte Inhalte entsperren',
    'grommasdietz.sudo.menu.unlocked' => 'Jetzt sperren. Geschützte Inhalte sperren sich nach {duration} ohne Aktivität.',
    'grommasdietz.sudo.text' => 'Bestätige, dass du es bist, um geschützte Inhalte für {duration} zu entsperren. Aktivität im Panel hält sie entsperrt.',
    'grommasdietz.sudo.passkey.text' => 'Dein Browser fragt nach dem Passkey dieses Kontos, zum Beispiel per Fingerabdruck oder Gesicht.',
    'grommasdietz.sudo.passkey.unsupported' => 'Dieser Browser unterstützt keine Passkeys. Wähle eine andere Methode.',
    'grommasdietz.sudo.noMethods' => 'Für dein Konto ist keine Bestätigung eingerichtet. Füge in deinen Kontoeinstellungen einen Passkey, eine Authenticator-App oder ein Passwort hinzu.',
    'grommasdietz.sudo.label.password' => 'Passwort',
    'grommasdietz.sudo.label.totp' => 'Code aus deiner Authenticator-App',
    'grommasdietz.sudo.label.email' => 'Code aus der E-Mail, die wir dir gesendet haben',
    'grommasdietz.sudo.label.code' => 'Code',
    'grommasdietz.sudo.method.webauthn' => 'Passkey verwenden',
    'grommasdietz.sudo.method.totp' => 'Authenticator-App verwenden',
    'grommasdietz.sudo.method.email' => 'Code per E-Mail senden',
    'grommasdietz.sudo.method.password' => 'Passwort verwenden',
    'grommasdietz.sudo.method.other' => 'Andere Methode verwenden',
    'grommasdietz.sudo.view.title' => 'Geschützte Inhalte',
    'grommasdietz.sudo.view.text' => 'Bestätige, dass du es bist, um dies zu öffnen.',
    'grommasdietz.sudo.field.text' => 'Geschützt. Entsperre, um anzuzeigen und zu bearbeiten.',
    'grommasdietz.sudo.notification.unlocked' => 'Für {duration} entsperrt',
    'grommasdietz.sudo.notification.locked' => 'Geschützte Inhalte sind gesperrt',
    'grommasdietz.sudo.notification.timeout' => 'Geschützte Inhalte wurden nach Inaktivität gesperrt',

    'error.grommasdietz.sudo.required' => 'Bestätige, dass du es bist. Entsperre geschützte Inhalte und versuche es erneut.',
    'error.grommasdietz.sudo.failed' => 'Die Bestätigung ist fehlgeschlagen. Versuche es erneut.',
    'error.grommasdietz.sudo.expired' => 'Die Bestätigung ist abgelaufen. Starte sie erneut.',
    'error.grommasdietz.sudo.unavailable' => 'Diese Bestätigungsmethode ist für dein Konto nicht verfügbar.',
    'error.grommasdietz.sudo.rateLimited' => 'Zu viele Versuche. Warte einen Moment und versuche es erneut.',
    'error.grommasdietz.sudo.session' => 'Zum Entsperren ist eine Panel-Sitzung nötig.',
];
