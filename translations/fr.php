<?php

declare(strict_types=1);

return [
    'grommasdietz.sudo' => 'Contenus protégés',
    'grommasdietz.sudo.lock' => 'Verrouiller',
    'grommasdietz.sudo.unlock' => 'Déverrouiller',
    'grommasdietz.sudo.unlockWithPasskey' => 'Déverrouiller avec une clé d’accès',
    'grommasdietz.sudo.menu.locked' => 'Déverrouiller les contenus protégés',
    'grommasdietz.sudo.menu.unlocked' => 'Verrouiller maintenant. Les contenus protégés se verrouillent après {duration} sans activité.',
    'grommasdietz.sudo.text' => 'Confirmez votre identité pour déverrouiller les contenus protégés pendant {duration}. Votre activité dans le Panel les garde déverrouillés.',
    'grommasdietz.sudo.passkey.text' => 'Votre navigateur demande la clé d’accès de ce compte, par exemple avec votre empreinte digitale ou votre visage.',
    'grommasdietz.sudo.passkey.unsupported' => 'Ce navigateur ne prend pas en charge les clés d’accès. Choisissez une autre méthode.',
    'grommasdietz.sudo.noMethods' => 'Aucune méthode de vérification n’est configurée pour votre compte. Ajoutez une clé d’accès, une application d’authentification ou un mot de passe dans les réglages de votre compte.',
    'grommasdietz.sudo.label.password' => 'Mot de passe',
    'grommasdietz.sudo.label.totp' => 'Code de votre application d’authentification',
    'grommasdietz.sudo.label.email' => 'Code de l’e-mail que nous vous avons envoyé',
    'grommasdietz.sudo.label.code' => 'Code',
    'grommasdietz.sudo.method.webauthn' => 'Utiliser une clé d’accès',
    'grommasdietz.sudo.method.totp' => 'Utiliser l’application d’authentification',
    'grommasdietz.sudo.method.email' => 'Envoyer un code par e-mail',
    'grommasdietz.sudo.method.password' => 'Utiliser le mot de passe',
    'grommasdietz.sudo.method.other' => 'Utiliser une autre méthode',
    'grommasdietz.sudo.view.title' => 'Contenus protégés',
    'grommasdietz.sudo.view.text' => 'Confirmez votre identité pour ouvrir ce contenu.',
    'grommasdietz.sudo.field.text' => 'Protégé. Déverrouillez pour afficher et modifier.',
    'grommasdietz.sudo.notification.unlocked' => 'Déverrouillé pendant {duration}',
    'grommasdietz.sudo.notification.locked' => 'Les contenus protégés sont verrouillés',
    'grommasdietz.sudo.notification.timeout' => 'Les contenus protégés ont été verrouillés après une période d’inactivité',

    'error.grommasdietz.sudo.required' => 'Confirmez votre identité pour continuer. Déverrouillez les contenus protégés, puis réessayez.',
    'error.grommasdietz.sudo.failed' => 'La vérification a échoué. Réessayez.',
    'error.grommasdietz.sudo.expired' => 'La vérification a expiré. Recommencez.',
    'error.grommasdietz.sudo.unavailable' => 'Cette méthode de vérification n’est pas disponible pour votre compte.',
    'error.grommasdietz.sudo.rateLimited' => 'Trop de tentatives. Patientez un moment, puis réessayez.',
    'error.grommasdietz.sudo.session' => 'Le déverrouillage nécessite une session du Panel.',
];
