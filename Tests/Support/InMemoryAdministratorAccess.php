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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\HttpFoundation\Request;

/**
 * An administrator held in memory, with the levels granted on each right, and
 * a write token, `genuine`, read from the field `_token` or the header
 * `X-CSRF-Token`.
 */
final class InMemoryAdministratorAccess implements AdministratorAccess
{
    public const string TOKEN = 'genuine';

    /**
     * @param array<string, list<AccessLevel>> $grants
     */
    public function __construct(
        private ?int $administratorId = null,
        private array $grants = [],
    ) {
    }

    /**
     * @param array<string, list<AccessLevel>> $grants
     */
    public function signIn(int $administratorId, array $grants = []): void
    {
        $this->administratorId = $administratorId;
        $this->grants = $grants;
    }

    /**
     * What the hosts give their editors: every right but the settings,
     * the custom code, the styles of the site and the import / export, at every level.
     *
     * @return array<string, list<AccessLevel>>
     */
    public static function editorGrants(): array
    {
        $grants = [];

        foreach (CmsResources::all() as $right) {
            if (!\in_array($right, [CmsResources::SETTINGS, CmsResources::CUSTOM_CODE, CmsResources::TRANSFER, CmsResources::STYLES], true)) {
                $grants[$right] = AccessLevel::cases();
            }
        }

        return $grants;
    }

    public function signOut(): void
    {
        $this->administratorId = null;
        $this->grants = [];
    }

    public function isSignedIn(): bool
    {
        return null !== $this->administratorId;
    }

    public function administratorId(): ?int
    {
        return $this->administratorId;
    }

    public function isGranted(string $right, AccessLevel $level): bool
    {
        return $this->isSignedIn() && \in_array($level, $this->grants[$right] ?? [], true);
    }

    public function isWriteGenuine(Request $request): bool
    {
        return self::TOKEN === ($request->request->get('_token') ?? $request->headers->get('X-CSRF-Token'));
    }

    public function writeToken(): string
    {
        return self::TOKEN;
    }

    public function signInUrl(Request $request): string
    {
        return '/sign-in?'.http_build_query(['back' => $request->getRequestUri()]);
    }
}
