<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Exception;

use Kirby\Exception\Exception;
use Throwable;

/**
 * A verification attempt that did not unlock sudo mode.
 *
 * Messages are generic and never reveal which part of a credential was wrong.
 * The status is never 401, because the Panel would sign the user out.
 */
final class VerificationException extends Exception
{
    protected static string $defaultFallback = 'The verification failed. Try again.';
    protected static int $defaultHttpCode = 403;
    protected static string $defaultKey = 'grommasdietz.sudo.failed';

    public static function failed(Throwable|null $previous = null): self
    {
        return new self(
            key: 'grommasdietz.sudo.failed',
            fallback: 'The verification failed. Try again.',
            httpCode: 403,
            previous: $previous,
        );
    }

    public static function expired(): self
    {
        return new self(
            key: 'grommasdietz.sudo.expired',
            fallback: 'The verification expired. Start again.',
            httpCode: 409,
        );
    }

    public static function unavailable(): self
    {
        return new self(
            key: 'grommasdietz.sudo.unavailable',
            fallback: 'This verification method is not available for your account.',
            httpCode: 400,
        );
    }

    public static function rateLimited(Throwable $previous): self
    {
        return new self(
            key: 'grommasdietz.sudo.rateLimited',
            fallback: 'Too many attempts. Wait a moment and try again.',
            httpCode: 429,
            previous: $previous,
        );
    }
}
