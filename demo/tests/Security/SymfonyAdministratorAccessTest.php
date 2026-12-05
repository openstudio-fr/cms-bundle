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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Symfony\Security\AdministratorIdentifiers;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Symfony\Security\CmsRoleVoter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use OpenStudio\CmsBundle\Tests\Contract\Security\AdministratorAccessContract;

/**
 * The access port in a Symfony application: the firewall signs a user in,
 * a group of administrators is a set of roles (one per right and level, or
 * the editor role), the token of a write is the CSRF token of the session.
 */
final class SymfonyAdministratorAccessTest extends KernelTestCase
{
    use AdministratorAccessContract;

    /** @var array<int, InMemoryUser> */
    private array $usersById = [];

    protected function setUp(): void
    {
        self::bootKernel();

        $request = Request::create('/admin/cms/pages');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $this->service(RequestStack::class, 'request_stack')->push($request);
    }

    protected function access(): AdministratorAccess
    {
        return $this->service(AdministratorAccess::class, 'test.'.AdministratorAccess::class);
    }

    protected function signIn(array $grants): int
    {
        $roles = [];

        foreach ($grants as $right => $levels) {
            foreach ($levels as $level) {
                $roles[] = CmsAttributes::role(CmsAttributes::of($right, $level));
            }
        }

        return $this->signInAs(new InMemoryUser('admin-'.bin2hex(random_bytes(6)), null, $roles));
    }

    protected function signInAgain(int $administratorId): void
    {
        $this->signInAs($this->usersById[$administratorId]);
    }

    protected function signInAsEditor(): void
    {
        $this->signInAs(new InMemoryUser('editor-'.bin2hex(random_bytes(6)), null, [CmsRoleVoter::EDITOR_ROLE]));
    }

    protected function signOut(): void
    {
        $this->tokens()->setToken(null);
    }

    /**
     * Signs the user in as the firewall does, and gives the number the table
     * holds for them: the adapter reads it there, it does not make it up.
     */
    private function signInAs(InMemoryUser $user): int
    {
        $this->tokens()->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $connection = $this->service(Connection::class, 'doctrine.dbal.default_connection');
        $id = $connection->fetchOne('SELECT id FROM '.AdministratorIdentifiers::TABLE.' WHERE user_identifier = ?', [$user->getUserIdentifier()]);

        if (false === $id) {
            $connection->insert(AdministratorIdentifiers::TABLE, ['user_identifier' => $user->getUserIdentifier()]);
            $id = $connection->lastInsertId();
        }

        $this->usersById[(int) $id] = $user;

        return (int) $id;
    }

    private function tokens(): TokenStorageInterface
    {
        return $this->service(TokenStorageInterface::class, 'security.untracked_token_storage');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
