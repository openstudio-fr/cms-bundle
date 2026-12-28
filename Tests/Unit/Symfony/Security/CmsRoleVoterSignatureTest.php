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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Security;

use OpenStudio\CmsBundle\Symfony\Security\CmsRoleVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The voter loads and votes on every `symfony/security-core` the bundle accepts: from 8.0 the fourth parameter of
 * `Voter::voteOnAttribute()` (`?Vote $vote`) is declared, and a voter without it is a fatal error when its class loads.
 * The behaviour of the voter is tested by the demonstration host (`demo/tests/Security/CmsRoleVoterTest`).
 */
final class CmsRoleVoterSignatureTest extends TestCase
{
    public function testTheVoterLoadsAndGrantsTheRightOfARole(): void
    {
        $voter = new CmsRoleVoter(new RoleHierarchy([]));
        $user = new InMemoryUser('editor', null, ['ROLE_CMS_PAGE_UPDATE']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new UsernamePasswordToken($user, 'main', $user->getRoles()), null, ['cms.page.update']));
    }
}
