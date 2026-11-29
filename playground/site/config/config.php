<?php

/**
 * The playground protects one example of every variant. See
 * docs/contributions/playground.md for what to try where.
 *
 * - Kirby's `system` area as a whole, by this config
 * - the `vault` page and its files, the `contract` page strictly, the
 *   `passport` file and every `client` account, by their blueprints
 * - the `apikey` site field, the `iban` admin field and, strictly, the
 *   `balance` field of the `ledger` page
 * - the areas of the `playground-areas` plugin, by their own declaration,
 *   except `contacts` and `journal`, which this config sets
 */
return [
    ...(require dirname(__DIR__, 3) . '/tools/playground-secrets.php'),
    'debug' => true,
    'grommasdietz.sudo' => [
        'areas' => [
            'system',
            // A plugin area without built-in support, locked as a whole.
            'contacts',
            // The site turns a plugin's own default off.
            'journal' => false,
        ],
        // A plugin without built-in support does not check its own API routes.
        'api' => ['playground/contacts', 'playground/contacts/*'],
    ],
];
