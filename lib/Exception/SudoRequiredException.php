<?php

declare(strict_types=1);

namespace GrommasDietz\Sudo\Exception;

use Kirby\Exception\Exception;

/**
 * The request needs a recent verification of the current user.
 *
 * Kirby renders it like its own exceptions: as JSON for API, dialog, drawer
 * and request routes, and as an error view elsewhere. The status is 423 and
 * never 401, because the Panel would sign the user out on a 401.
 */
final class SudoRequiredException extends Exception
{
    protected static string $defaultFallback = 'Verify it’s you to continue.';

    protected static int $defaultHttpCode = 423;

    protected static string $defaultKey = 'grommasdietz.sudo.required';
}
