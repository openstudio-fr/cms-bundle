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

namespace App\Tests\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Symfony\Security\CmsRoleVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * What a Symfony application writes to grant the rights of the product: the
 * names of the attributes, and the roles the voter reads.
 */
final class CmsRoleVoterTest extends TestCase
{
    public function testAnAttributeIsTheRightAndTheLevel(): void
    {
        self::assertSame('cms.page.update', CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update));
        self::assertSame('cms.form.answers.export.view', CmsAttributes::of(CmsResources::FORM_ANSWERS_EXPORT, AccessLevel::View));
        self::assertSame('cms.custom-code.delete', CmsAttributes::of(CmsResources::CUSTOM_CODE, AccessLevel::Delete));
        self::assertSame('ROLE_CMS_CUSTOM_CODE_DELETE', CmsAttributes::role('cms.custom-code.delete'));
    }

    public function testEachAttributeHasItsOwnRole(): void
    {
        $attributes = array_keys(CmsAttributes::rights());
        $roles = array_map(CmsAttributes::role(...), $attributes);

        self::assertCount(\count(CmsResources::all()) * \count(AccessLevel::cases()), $attributes);
        self::assertSame($roles, array_unique($roles), 'No two attributes share a role.');
    }

    public function testTheRoleOfAnAttributeGrantsThatAttributeAlone(): void
    {
        $voter = new CmsRoleVoter(new RoleHierarchy([]));
        $token = $this->tokenWith(['ROLE_CMS_PAGE_UPDATE']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, null, ['cms.page.update']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, ['cms.page.view']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, ['cms.page.publish.update']));
    }

    public function testTheRolesOfTheProductAreReachedThroughTheHierarchyOfTheApplication(): void
    {
        $voter = new CmsRoleVoter(new RoleHierarchy(['ROLE_WEBMASTER' => [CmsRoleVoter::EDITOR_ROLE]]));
        $token = $this->tokenWith(['ROLE_WEBMASTER']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, null, ['cms.page.delete']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, ['cms.settings.view']));
    }

    public function testTheAdministratorsHoldEveryRight(): void
    {
        $voter = new CmsRoleVoter(new RoleHierarchy([]));
        $token = $this->tokenWith([CmsRoleVoter::ADMIN_ROLE]);

        foreach (array_keys(CmsAttributes::rights()) as $attribute) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, null, [$attribute]), $attribute);
        }
    }

    public function testItAbstainsOnAnyOtherAttribute(): void
    {
        $voter = new CmsRoleVoter(new RoleHierarchy([]));
        $token = $this->tokenWith([CmsRoleVoter::ADMIN_ROLE]);

        foreach (['ROLE_CMS_ADMIN', 'cms.page', 'cms.unknown.view', 'cms.page.publish', 'admin.cms.page'] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, null, [$attribute]), $attribute);
        }
    }

    /**
     * @param list<string> $roles
     */
    private function tokenWith(array $roles): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new InMemoryUser('someone', null, $roles), 'main', $roles);
    }
}
