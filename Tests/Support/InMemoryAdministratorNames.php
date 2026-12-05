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

use OpenStudio\CmsBundle\Security\AdministratorNames;

/**
 * The names of administrators held in memory, by the rule of the Thelia adapter: the first and last name, else the login.
 */
final class InMemoryAdministratorNames implements AdministratorNames
{
    /** @var array<int, array{firstName: string, lastName: string, login: string}> */
    private array $administrators = [];

    public function add(int $administratorId, string $login, string $firstName = '', string $lastName = ''): void
    {
        $this->administrators[$administratorId] = ['firstName' => $firstName, 'lastName' => $lastName, 'login' => $login];
    }

    public function displayName(?int $administratorId): ?string
    {
        $administrator = null === $administratorId ? null : ($this->administrators[$administratorId] ?? null);

        if (null === $administrator) {
            return null;
        }

        $name = trim($administrator['firstName'].' '.$administrator['lastName']);

        return '' !== $name ? $name : $administrator['login'];
    }
}
