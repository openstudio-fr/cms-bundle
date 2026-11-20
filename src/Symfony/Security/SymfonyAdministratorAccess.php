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

namespace OpenStudio\CmsBundle\Symfony\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The administrators of a Symfony application: whoever the firewall signed
 * in, granted the attributes `cms.<right>.<level>` by Symfony Security (the
 * roles of CmsRoleVoter, or the voters of the host), and a write carries the
 * CSRF token of the session.
 */
final readonly class SymfonyAdministratorAccess implements AdministratorAccess
{
    public const string TOKEN_ID = 'openstudio_cms';

    private const string TOKEN_FIELD = '_token';
    private const string TOKEN_HEADER = 'X-CSRF-Token';

    public function __construct(
        private Security $security,
        private CsrfTokenManagerInterface $tokens,
        private AdministratorIdentifiers $identifiers,
        private UrlGeneratorInterface $urls,
        private string $signInRoute,
    ) {
    }

    public function isSignedIn(): bool
    {
        return null !== $this->security->getUser();
    }

    public function administratorId(): ?int
    {
        $user = $this->security->getUser();

        return null === $user ? null : $this->identifiers->of($user->getUserIdentifier());
    }

    public function isGranted(string $right, AccessLevel $level): bool
    {
        return $this->isSignedIn() && $this->security->isGranted(CmsAttributes::of($right, $level));
    }

    public function isWriteGenuine(Request $request): bool
    {
        $token = $request->request->get(self::TOKEN_FIELD);

        if (!\is_string($token) || '' === $token) {
            $token = $request->headers->get(self::TOKEN_HEADER);
        }

        return \is_string($token) && '' !== $token
            && $this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $token));
    }

    public function writeToken(): string
    {
        return $this->tokens->getToken(self::TOKEN_ID)->getValue();
    }

    public function signInUrl(Request $request): string
    {
        return $this->urls->generate($this->signInRoute, ['_target_path' => $request->getRequestUri()]);
    }
}
