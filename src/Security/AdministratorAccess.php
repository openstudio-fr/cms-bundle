<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * What the product asks of its host about the administrators: who is signed
 * in, what they may do, whether a write is genuine, and where to sign in.
 *
 * The rights are the names of CmsResources; the host decides how they are
 * granted (profiles of Thelia, roles of a Symfony application).
 */
interface AdministratorAccess
{
    /** False with nobody signed in: a visitor, a command, a message handler. */
    public function isSignedIn(): bool;

    /**
     * The identifier recorded as the author of what is created or changed;
     * null with nobody signed in, and nothing is recorded then.
     */
    public function administratorId(): ?int;

    /** False with nobody signed in. */
    public function isGranted(string $right, AccessLevel $level): bool;

    /**
     * Whether a request that writes carries the token the screens send with
     * it (a field of the body or a header, as the host sets it).
     */
    public function isWriteGenuine(Request $request): bool;

    /**
     * The token a screen sends with each write, in the `_token` field of the
     * body or the `X-CSRF-Token` header: the same for the whole session.
     */
    public function writeToken(): string;

    /** The sign-in screen, told to send the administrator back to the request's address. */
    public function signInUrl(Request $request): string;
}
