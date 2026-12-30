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

use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Grants the attributes of the product (`cms.page.update`) from the roles of
 * the user, through the role hierarchy of the application:
 * - `ROLE_CMS_ADMIN`: every right, at every level;
 * - `ROLE_CMS_EDITOR`: every right but the settings, the custom code, the styles of the site and the import / export;
 * - `ROLE_CMS_PAGE_UPDATE` and the like: one right at one level.
 *
 * It abstains on any other attribute. A host adds its own voters next to it,
 * or removes this service to grant the attributes its own way.
 *
 * @extends Voter<string, mixed>
 */
final class CmsRoleVoter extends Voter
{
    public const string ADMIN_ROLE = 'ROLE_CMS_ADMIN';
    public const string EDITOR_ROLE = 'ROLE_CMS_EDITOR';

    /** What the editors may not touch: what applies to every page of the site, or takes the whole of it. */
    private const array OUTSIDE_THE_EDITORS = [CmsResources::SETTINGS, CmsResources::CUSTOM_CODE, CmsResources::TRANSFER, CmsResources::STYLES];

    /** @var array<string, string> */
    private readonly array $rights;

    public function __construct(
        private readonly RoleHierarchyInterface $roles,
    ) {
        $this->rights = CmsAttributes::rights();
    }

    public function supportsAttribute(string $attribute): bool
    {
        return isset($this->rights[$attribute]);
    }

    public function supportsType(string $subjectType): bool
    {
        return true;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute);
    }

    // `$vote`: declared by `Voter` from symfony/security-core 8.0 (a comment before): a voter without it does not load there.
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $held = $this->roles->getReachableRoleNames($token->getRoleNames());

        return [] !== array_intersect($this->rolesGranting($attribute), $held);
    }

    /**
     * @return list<string>
     */
    private function rolesGranting(string $attribute): array
    {
        $roles = [self::ADMIN_ROLE, CmsAttributes::role($attribute)];

        if (!\in_array($this->rights[$attribute], self::OUTSIDE_THE_EDITORS, true)) {
            $roles[] = self::EDITOR_ROLE;
        }

        return $roles;
    }
}
